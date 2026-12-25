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

        return $this->paginated($query->paginate((int) $request->query('per_page', 20)));
    }

    public function show(int $id): JsonResponse
    {
        $product = Product::query()
            ->with(['conditionGrade', 'attributeValues'])
            ->where('store_id', StoreContext::id())
            ->findOrFail($id);

        return $this->ok($product);
    }

    /**
     * 扫码查重 / 历史复用（PC 扫码枪与小程序摄像头扫码共用）
     */
    public function scanCheck(Request $request): JsonResponse
    {
        $imei = trim((string) $request->query('imei', ''));
        if ($imei === '') {
            return $this->fail('请提供 IMEI / SN', 422);
        }

        $active = Product::query()
            ->with(['conditionGrade', 'attributeValues'])
            ->where('active_imei_key', StoreContext::id().':'.$imei)
            ->first();

        if ($active) {
            return $this->ok([
                'state' => 'active_exists',
                'product' => $active,
                'message' => "该 IMEI 已存在于本店（状态：{$active->status->label()}）",
            ]);
        }

        $sold = Product::query()
            ->with(['conditionGrade', 'attributeValues'])
            ->where('imei', $imei)
            ->where('status', ProductStatus::Sold->value)
            ->orderByDesc('sold_at')
            ->first();

        if ($sold) {
            return $this->ok([
                'state' => 'sold_history',
                'product' => $sold,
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
        $data = $this->validatePayload($request);
        /** @var Admin $operator */
        $operator = $request->user();

        if (! empty($data['submit_audit']) && ! $this->operatorHasPermission($operator, 'product:submit')) {
            return $this->fail('当前角色缺少提交审核权限（product:submit），请保存草稿', 403);
        }

        $product = $action->execute($data, $operator);

        $msg = match ($product->status) {
            ProductStatus::PendingAudit => '已提交总后台审核，通过后自动在小程序上架',
            ProductStatus::OnSale => '免审白名单生效，商品已直接上架',
            default => '已保存草稿，可在 PC 或小程序继续完善后提交审核',
        };

        return $this->ok($product->load(['conditionGrade', 'attributeValues']), $msg);
    }

    public function update(Request $request, int $id, UpsertProductAction $action): JsonResponse
    {
        $product = Product::query()->where('store_id', StoreContext::id())->findOrFail($id);
        $data = $this->validatePayload($request, true);
        /** @var Admin $operator */
        $operator = $request->user();

        if (! empty($data['submit_audit']) && ! $this->operatorHasPermission($operator, 'product:submit')) {
            return $this->fail('当前角色缺少提交审核权限（product:submit），请保存草稿', 403);
        }

        $updated = $action->execute($data, $operator, $product);

        $msg = $updated->status === ProductStatus::PendingAudit
            ? '已保存修改并提交/退回总后台审核'
            : '商品已更新';

        return $this->ok($updated->load(['conditionGrade', 'attributeValues']), $msg);
    }

    public function submitAudit(Request $request, int $id, UpsertProductAction $action): JsonResponse
    {
        $product = Product::query()->where('store_id', StoreContext::id())->findOrFail($id);
        if (! in_array($product->status, [ProductStatus::Draft, ProductStatus::Rejected, ProductStatus::OffShelf], true)) {
            return $this->fail('当前状态不可提交审核', 422);
        }

        /** @var Admin $operator */
        $operator = $request->user();
        $store = Store::query()->findOrFail(StoreContext::id());
        $canSkip = ! SystemConfig::getValue('product_audit_enabled', true) || $store->skip_audit;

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

        return $this->ok($product->fresh(), $canSkip ? '免审生效，已上架' : '已提交总后台审核');
    }

    public function batchSubmitAudit(Request $request, UpsertProductAction $action): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        /** @var Admin $operator */
        $operator = $request->user();
        $store = Store::query()->findOrFail(StoreContext::id());
        $canSkip = ! SystemConfig::getValue('product_audit_enabled', true) || $store->skip_audit;
        $nextStatus = $canSkip ? ProductStatus::OnSale : ProductStatus::PendingAudit;

        $products = Product::query()
            ->where('store_id', StoreContext::id())
            ->whereIn('id', $data['ids'])
            ->whereIn('status', [ProductStatus::Draft->value, ProductStatus::Rejected->value, ProductStatus::OffShelf->value])
            ->get();

        foreach ($products as $product) {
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
            return $this->fail('已售商品不支持改价', 422);
        }

        $data = $request->validate([
            'price_peer' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
        ]);

        $needReaudit = $product->status === ProductStatus::OnSale
            && (bool) SystemConfig::getValue('audit_required_on_price_change', false);

        $product->update([
            'price_peer' => number_format((float) $data['price_peer'], 2, '.', ''),
            'status' => $needReaudit ? ProductStatus::PendingAudit : $product->status,
            'submitted_at' => $needReaudit ? now() : $product->submitted_at,
        ]);

        $action->syncStoreOnSaleCount($product->store_id);

        return $this->ok($product->fresh(), $needReaudit ? '改价已提交重审' : '同行价已更新');
    }

    public function offShelf(int $id, UpsertProductAction $action): JsonResponse
    {
        $product = Product::query()->where('store_id', StoreContext::id())->findOrFail($id);
        if ($product->status === ProductStatus::Sold) {
            return $this->fail('已售商品不可下架', 422);
        }

        $product->update(['status' => ProductStatus::OffShelf]);
        $action->syncStoreOnSaleCount($product->store_id);

        return $this->ok($product->fresh(), '商品已下架');
    }

    public function markSold(Request $request, int $id, UpsertProductAction $action): JsonResponse
    {
        $product = Product::query()->where('store_id', StoreContext::id())->findOrFail($id);
        if ($product->status === ProductStatus::Sold) {
            return $this->fail('该商品已标记已售', 422);
        }

        $data = $request->validate([
            'sold_price' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
        ]);

        $product->update([
            'status' => ProductStatus::Sold,
            'sold_price' => number_format((float) $data['sold_price'], 2, '.', ''),
            'sold_at' => now(),
            'active_imei_key' => null, // 释放 IMEI 唯一键，允许二次回收重录
        ]);

        $action->recordDailySold($product->store_id, (float) $data['sold_price']);
        $action->syncStoreOnSaleCount($product->store_id);

        return $this->ok($product->fresh(), '已标记为已售，IMEI 已释放支持二次回收');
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

    private function validatePayload(Request $request, bool $isUpdate = false): array
    {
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
            'images' => ['required', 'array', 'min:1', 'max:9'],
            'images.*' => ['string', 'max:500'],
            'attribute_values' => ['nullable', 'array'],
            'custom_attrs' => ['nullable', 'array'],
            'remark' => ['nullable', 'string', 'max:500'],
            'publish_source' => ['nullable', 'in:1,2'],
            'submit_audit' => ['nullable', 'boolean'],
        ]);
    }
}
