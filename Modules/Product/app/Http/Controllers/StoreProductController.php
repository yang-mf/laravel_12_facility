<?php

declare(strict_types=1);

namespace Modules\Product\Http\Controllers;

use App\Support\ApiResponse;
use App\Support\Enums\AuditAction;
use App\Support\Enums\ProductStatus;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Product\Actions\UpsertProductAction;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductAuditLog;
use Modules\Store\Models\Store;
use Modules\System\Models\Admin;
use Modules\System\Models\SystemConfig;

class StoreProductController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        /** @var Admin $operator */
        $operator = $request->user();
        $canViewCost = $this->operatorHasPermission($operator, 'product:cost');

        $query = Product::query()
            ->with(['conditionGrade', 'attributeValues'])
            ->orderByDesc('updated_at');

        $statusParam = $request->query('status');
        if ($statusParam !== null && $statusParam !== '' && $statusParam !== 'undefined' && $statusParam !== 'null' && is_numeric($statusParam)) {
            $query->where('status', (int) $statusParam);
        }
        $kw = trim((string) $request->query('keyword', ''));
        if ($kw !== '' && $kw !== 'undefined' && $kw !== 'null') {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$kw}%")->orWhere('imei', 'like', "%{$kw}%"));
        }

        $paginator = $query->paginate(min(max((int) $request->query('per_page', 20), 1), 100));
        $items = collect($paginator->items())
            ->map(fn (Product $p) => $p->toStoreArray($canViewCost))
            ->all();

        return $this->paginated($paginator, $items);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        /** @var Admin $operator */
        $operator = $request->user();
        $canViewCost = $this->operatorHasPermission($operator, 'product:cost');

        $product = Product::query()
            ->with(['conditionGrade', 'attributeValues'])
            ->where('store_id', StoreContext::id())
            ->findOrFail($id);

        return $this->ok($product->toStoreArray($canViewCost));
    }

    /**
     * 扫码查重 / 历史复用（PC 扫码枪与小程序摄像头扫码共用）
     */
    public function scanCheck(Request $request): JsonResponse
    {
        $imei = trim((string) $request->query('imei', ''));
        if ($imei === '') {
            return $this->fail('请先输入或扫描手机串号（IMEI）再查重', 422);
        }

        $active = Product::query()
            ->with(['conditionGrade', 'attributeValues'])
            ->where('active_imei_key', StoreContext::id().':'.$imei)
            ->first();

        /** @var Admin $operator */
        $operator = $request->user();
        $canViewCost = $this->operatorHasPermission($operator, 'product:cost');

        if ($active) {
            return $this->ok([
                'state' => 'active_exists',
                'product' => $active->toStoreArray($canViewCost),
                'message' => "该 IMEI 已存在于本店（状态：{$active->status->label()}）",
            ]);
        }

        $sold = Product::query()
            ->with(['conditionGrade', 'attributeValues'])
            ->where('store_id', StoreContext::id())
            ->where('imei', $imei)
            ->where('status', ProductStatus::Sold->value)
            ->orderByDesc('sold_at')
            ->first();

        if ($sold) {
            return $this->ok([
                'state' => 'sold_history',
                'product' => $sold->toStoreArray($canViewCost),
                'message' => '检测到本店历史已售记录，可一键复用型号与参数重新录货',
            ]);
        }

        return $this->ok([
            'state' => 'new',
            'product' => null,
            'message' => '全新 IMEI，可直接录货',
        ]);
    }

    public function store(Request $request, UpsertProductAction $action): JsonResponse
    {
        /** @var Admin $operator */
        $operator = $request->user();
        $canCost = $this->operatorHasPermission($operator, 'product:cost');
        $data = $this->validatePayload($request, false, $canCost);

        if (! empty($data['submit_audit']) && ! $this->operatorHasPermission($operator, 'product:submit')) {
            return $this->fail('您的账号没有「提交审核」的权限，请先点「保存草稿」，再联系店长协助提交', 403);
        }

        $product = $action->execute($data, $operator, null, $canCost);

        $msg = match ($product->status) {
            ProductStatus::PendingAudit => '已提交总后台审核，通过后自动在小程序上架',
            ProductStatus::OnSale => '免审白名单生效，商品已直接上架',
            default => '已保存草稿，可在 PC 或小程序继续完善后提交审核',
        };

        return $this->ok($product->load(['conditionGrade', 'attributeValues'])->toStoreArray($canCost), $msg);
    }

    public function update(Request $request, int $id, UpsertProductAction $action): JsonResponse
    {
        $product = Product::query()->where('store_id', StoreContext::id())->findOrFail($id);
        /** @var Admin $operator */
        $operator = $request->user();
        $canCost = $this->operatorHasPermission($operator, 'product:cost');
        $data = $this->validatePayload($request, true, $canCost);

        if (! empty($data['submit_audit']) && ! $this->operatorHasPermission($operator, 'product:submit')) {
            return $this->fail('您的账号没有「提交审核」的权限，请先点「保存草稿」，再联系店长协助提交', 403);
        }

        $updated = $action->execute($data, $operator, $product, $canCost);

        $msg = $updated->status === ProductStatus::PendingAudit
            ? '已保存修改并提交/退回总后台审核'
            : '商品已更新';

        return $this->ok($updated->load(['conditionGrade', 'attributeValues'])->toStoreArray($canCost), $msg);
    }

    public function submitAudit(Request $request, int $id, UpsertProductAction $action): JsonResponse
    {
        $product = Product::query()->where('store_id', StoreContext::id())->findOrFail($id);
        if (! in_array($product->status, [ProductStatus::Draft, ProductStatus::Rejected, ProductStatus::OffShelf], true)) {
            return $this->fail('只有草稿、已驳回或已下架的商品才能提交审核，请刷新列表查看最新状态', 422);
        }

        /** @var Admin $operator */
        $operator = $request->user();
        $store = Store::query()->findOrFail(StoreContext::id());
        // 被平台强制下架的商品必须重新经过人工审核，不能走免审直接上架
        $canSkip = ! $product->forced_off_shelf
            && (! SystemConfig::getValue('product_audit_enabled', true) || $store->skip_audit);

        $nextStatus = $canSkip ? ProductStatus::OnSale : ProductStatus::PendingAudit;
        $product->update([
            'status' => $nextStatus,
            'submitted_at' => now(),
            'reject_reason' => null,
            'forced_off_shelf' => $nextStatus === ProductStatus::OnSale ? false : $product->forced_off_shelf,
            'published_at' => $nextStatus === ProductStatus::OnSale ? now() : $product->published_at,
        ]);

        ProductAuditLog::query()->create([
            'product_id' => $product->id,
            'store_id' => $product->store_id,
            'submitter_name' => $operator->real_name,
            'action' => AuditAction::Submit->value,
            'reason' => $product->has_sensitive_hit
                ? '系统预检命中敏感词：'.implode('、', $product->sensitive_keywords ?? [])
                : null,
            'snapshot_json' => $product->makeAuditSnapshot(),
            'created_at' => now(),
        ]);

        if ($nextStatus === ProductStatus::OnSale) {
            $action->recordDailyPublished($product->store_id);
        }
        $action->syncStoreOnSaleCount($product->store_id);

        $canViewCost = $this->operatorHasPermission($operator, 'product:cost');

        return $this->ok($product->fresh()->toStoreArray($canViewCost), $canSkip ? '免审生效，已上架' : '已提交总后台审核');
    }

    public function batchSubmitAudit(Request $request, UpsertProductAction $action): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => '请先勾选要提交审核的商品',
            'ids.min' => '请至少勾选 1 件商品后再提交',
            'ids.max' => '一次最多批量提交 200 件商品，请分批操作',
        ]);

        /** @var Admin $operator */
        $operator = $request->user();
        $store = Store::query()->findOrFail(StoreContext::id());
        $storeCanSkip = ! SystemConfig::getValue('product_audit_enabled', true) || $store->skip_audit;

        $products = Product::query()
            ->where('store_id', StoreContext::id())
            ->whereIn('id', $data['ids'])
            ->whereIn('status', [ProductStatus::Draft->value, ProductStatus::Rejected->value, ProductStatus::OffShelf->value])
            ->get();

        foreach ($products as $product) {
            $itemCanSkip = $storeCanSkip && ! $product->forced_off_shelf;
            $nextStatus = $itemCanSkip ? ProductStatus::OnSale : ProductStatus::PendingAudit;
            $product->update([
                'status' => $nextStatus,
                'submitted_at' => now(),
                'reject_reason' => null,
                'forced_off_shelf' => $nextStatus === ProductStatus::OnSale ? false : $product->forced_off_shelf,
                'published_at' => $nextStatus === ProductStatus::OnSale ? now() : $product->published_at,
            ]);

            ProductAuditLog::query()->create([
                'product_id' => $product->id,
                'store_id' => $product->store_id,
                'submitter_name' => $operator->real_name,
                'action' => AuditAction::Submit->value,
                'reason' => $product->has_sensitive_hit
                    ? '系统预检命中敏感词：'.implode('、', $product->sensitive_keywords ?? [])
                    : null,
                'snapshot_json' => $product->makeAuditSnapshot(),
                'created_at' => now(),
            ]);
            if ($nextStatus === ProductStatus::OnSale) {
                $action->recordDailyPublished($product->store_id);
            }
        }

        $action->syncStoreOnSaleCount($store->id);

        return $this->ok(['submitted_count' => $products->count()], "已批量提交 {$products->count()} 件商品");
    }

    public function updatePrice(Request $request, int $id, UpsertProductAction $action): JsonResponse
    {
        $product = Product::query()->where('store_id', StoreContext::id())->findOrFail($id);
        if ($product->status === ProductStatus::Sold) {
            return $this->fail('这件商品已经卖掉了，不能再改同行价', 422);
        }

        $data = $request->validate([
            'price_peer' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
        ], [
            'price_peer.required' => '请填写新的同行价',
            'price_peer.numeric' => '同行价请填写数字（如 3299.50）',
            'price_peer.min' => '同行价必须大于 0，请重新填写',
            'price_peer.max' => '同行价金额太大，请检查是否多输了数字',
            'price_peer.decimal' => '同行价最多保留两位小数（如 3299.50）',
        ]);

        $needReaudit = $product->status === ProductStatus::OnSale
            && (bool) SystemConfig::getValue('audit_required_on_price_change', false);

        $product->update([
            'price_peer' => number_format((float) $data['price_peer'], 2, '.', ''),
            'status' => $needReaudit ? ProductStatus::PendingAudit : $product->status,
            'submitted_at' => $needReaudit ? now() : $product->submitted_at,
        ]);

        $action->syncStoreOnSaleCount($product->store_id);
        /** @var Admin $operator */
        $operator = $request->user();
        $canViewCost = $this->operatorHasPermission($operator, 'product:cost');

        return $this->ok($product->fresh()->toStoreArray($canViewCost), $needReaudit ? '改价已提交重审' : '同行价已更新');
    }

    public function offShelf(Request $request, int $id, UpsertProductAction $action): JsonResponse
    {
        $product = Product::query()->where('store_id', StoreContext::id())->findOrFail($id);
        if ($product->status === ProductStatus::Sold) {
            return $this->fail('这件商品已经卖掉了，不用再下架', 422);
        }

        $product->update(['status' => ProductStatus::OffShelf]);
        $action->syncStoreOnSaleCount($product->store_id);
        /** @var Admin $operator */
        $operator = $request->user();
        $canViewCost = $this->operatorHasPermission($operator, 'product:cost');

        return $this->ok($product->fresh()->toStoreArray($canViewCost), '商品已下架');
    }

    public function markSold(Request $request, int $id, UpsertProductAction $action): JsonResponse
    {
        $product = Product::query()->where('store_id', StoreContext::id())->findOrFail($id);
        if ($product->status === ProductStatus::Sold) {
            return $this->fail('这件商品已经标记为已售，不用重复操作', 422);
        }

        $rawSold = $request->input('sold_price');
        if ($rawSold === '' || $rawSold === 'null' || $rawSold === 'undefined') {
            $request->merge(['sold_price' => null]);
        }

        $data = $request->validate([
            'sold_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
        ], [
            'sold_price.numeric' => '成交售价请填写数字（不填也可以直接确认）',
            'sold_price.min' => '成交售价不能是负数，请重新填写',
            'sold_price.max' => '成交售价金额太大，请检查是否多输了数字',
            'sold_price.decimal' => '成交售价最多保留两位小数（如 3500.00）',
        ]);

        $soldPriceVal = isset($data['sold_price']) && $data['sold_price'] !== null
            ? (float) $data['sold_price']
            : null;

        $product->update([
            'status' => ProductStatus::Sold,
            'sold_price' => $soldPriceVal !== null ? number_format($soldPriceVal, 2, '.', '') : null,
            'sold_at' => now(),
            'active_imei_key' => null, // 释放 IMEI 唯一键，允许二次回收重录
        ]);

        $action->recordDailySold($product->store_id, $soldPriceVal);
        $action->syncStoreOnSaleCount($product->store_id);

        /** @var Admin $operator */
        $operator = $request->user();
        $canViewCost = $this->operatorHasPermission($operator, 'product:cost');

        return $this->ok($product->fresh()->toStoreArray($canViewCost), '已标记为已售，IMEI 已释放支持二次回收');
    }

    public function auditLogs(int $id): JsonResponse
    {
        $product = Product::query()->where('store_id', StoreContext::id())->findOrFail($id);

        return $this->ok($product->auditLogs()->get());
    }

    private function operatorHasPermission(Admin $operator, string $permission): bool
    {
        if ($operator->primaryRole?->permissions()->where('name', $permission)->exists()) {
            return true;
        }

        return $operator->can($permission);
    }

    private function validatePayload(Request $request, bool $isUpdate = false, bool $requireCost = false): array
    {
        foreach (['cost_price', 'stocked_at'] as $nullableField) {
            if ($request->has($nullableField)) {
                $raw = $request->input($nullableField);
                if ($raw === '' || $raw === 'null' || $raw === 'undefined') {
                    $request->merge([$nullableField => null]);
                }
            }
        }

        return $request->validate([
            'imei' => $isUpdate
                ? ['sometimes', 'string', 'min:4', 'max:64']
                : ['required', 'string', 'min:4', 'max:64'],
            'title' => ['nullable', 'string', 'max:150'],
            'category_l1_id' => ['required', 'integer', 'exists:categories,id'],
            'category_l2_id' => ['required', 'integer', 'exists:categories,id'],
            'category_l3_id' => ['required', 'integer', 'exists:categories,id'],
            'device_type' => ['nullable', 'in:1,2'],
            'condition_grade_id' => ['nullable', 'integer', 'exists:condition_grades,id'],
            'price_peer' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'cost_price' => $requireCost
                ? ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2']
                : ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'stocked_at' => ['nullable', 'date'],
            'images' => ['required', 'array', 'min:1', 'max:9'],
            'images.*' => ['string', 'max:500'],
            'attribute_values' => ['nullable', 'array'],
            'custom_attrs' => ['nullable', 'array'],
            'remark' => ['nullable', 'string', 'max:500'],
            'publish_source' => ['nullable', 'in:1,2'],
            'submit_audit' => ['nullable', 'boolean'],
        ], [
            'imei.required' => '请先输入或扫描手机串号（IMEI）',
            'imei.min' => '手机串号（IMEI）至少需要 4 位，请补充完整',
            'imei.max' => '手机串号（IMEI）太长了，请检查是否误扫了其他内容',
            'category_l1_id.required' => '请选择一级品类（如手机、平板）',
            'category_l2_id.required' => '请选择二级品牌',
            'category_l3_id.required' => '请选择三级型号',
            'images.required' => '请至少上传 1 张商品实拍图（第一张会自动设为封面）',
            'images.min' => '请至少上传 1 张商品实拍图（第一张会自动设为封面）',
            'images.max' => '最多只能上传 9 张实拍图，请删除多余图片后再保存',
            'cost_price.required' => '请填写进货成本价，方便系统统计门店成本和利润',
            'cost_price.numeric' => '成本价请填写有效数字（如 2800 或 2800.50）',
            'cost_price.min' => '成本价不能是负数，请重新填写',
            'cost_price.max' => '成本价金额太大，请检查是否多输了数字',
            'cost_price.decimal' => '成本价最多保留两位小数（如 2800.50）',
            'price_peer.required' => '请填写同行价',
            'price_peer.numeric' => '同行价请填写有效数字（如 3299.50）',
            'price_peer.min' => '同行价必须大于 0，请重新填写',
            'price_peer.max' => '同行价金额太大，请检查是否多输了数字',
            'price_peer.decimal' => '同行价最多保留两位小数（如 3299.50）',
            'stocked_at.date' => '入库时间格式不对，请重新点击选择日期和时间',
            'remark.max' => '备注内容太长了，请精简到 500 字以内',
        ]);
    }
}
