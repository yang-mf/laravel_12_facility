<?php

declare(strict_types=1);

namespace Modules\Product\Http\Controllers;

use App\Support\ApiResponse;
use App\Support\Enums\AuditAction;
use App\Support\Enums\ProductStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Product\Actions\UpsertProductAction;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductAuditLog;
use Modules\System\Models\Admin;

class AdminProductAuditController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $query = Product::query()
            ->withoutGlobalScopes()
            ->with(['store', 'conditionGrade'])
            ->orderByDesc('updated_at');

        if ($request->filled('store_id')) {
            $query->where('store_id', (int) $request->query('store_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', (int) $request->query('status'));
        }
        if ($request->filled('keyword')) {
            $kw = trim((string) $request->query('keyword'));
            $query->where(fn ($q) => $q->where('title', 'like', "%{$kw}%")->orWhere('imei', 'like', "%{$kw}%")->orWhere('spu_code', 'like', "%{$kw}%"));
        }

        return $this->paginated($query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function auditQueue(): JsonResponse
    {
        $items = Product::query()
            ->withoutGlobalScopes()
            ->with(['store', 'conditionGrade'])
            ->where('status', ProductStatus::PendingAudit->value)
            ->orderByDesc('has_sensitive_hit')
            ->orderBy('submitted_at')
            ->get();

        return $this->ok($items);
    }

    public function pendingAuditCount(): JsonResponse
    {
        $count = Product::query()
            ->withoutGlobalScopes()
            ->where('status', ProductStatus::PendingAudit->value)
            ->count();

        return $this->ok(['count' => $count]);
    }

    public function approve(Request $request, int $id, UpsertProductAction $action): JsonResponse
    {
        $product = Product::query()->withoutGlobalScopes()->findOrFail($id);
        if ($product->status !== ProductStatus::PendingAudit) {
            return $this->fail('只有「待审核」的商品才能点通过，请刷新列表查看最新状态', 422);
        }
        /** @var Admin $auditor */
        $auditor = $request->user();

        $product->update([
            'status' => ProductStatus::OnSale,
            'forced_off_shelf' => false,
            'reject_reason' => null,
            'audited_at' => now(),
            'audited_by' => $auditor->id,
            'audited_by_name' => $auditor->real_name,
            'published_at' => $product->published_at ?? now(),
        ]);

        ProductAuditLog::query()->create([
            'product_id' => $product->id,
            'store_id' => $product->store_id,
            'submitter_name' => $product->created_by_name,
            'auditor_name' => $auditor->real_name,
            'action' => AuditAction::Approve->value,
            'snapshot_json' => $product->makeAuditSnapshot(),
            'created_at' => now(),
        ]);

        $action->recordDailyPublished($product->store_id);
        $action->syncStoreOnSaleCount($product->store_id);

        return $this->ok($product->fresh(), '审核通过，商品已在小程序上架');
    }

    public function batchApprove(Request $request, UpsertProductAction $action): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => '请先勾选要审核通过的商品',
            'ids.min' => '请至少勾选 1 件商品后再批量通过',
            'ids.max' => '一次最多批量通过 200 件商品，请分批操作',
        ]);

        /** @var Admin $auditor */
        $auditor = $request->user();
        $products = Product::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $data['ids'])
            ->where('status', ProductStatus::PendingAudit->value)
            ->get();

        $touchedStores = [];
        foreach ($products as $product) {
            $product->update([
                'status' => ProductStatus::OnSale,
                'forced_off_shelf' => false,
                'reject_reason' => null,
                'audited_at' => now(),
                'audited_by' => $auditor->id,
                'audited_by_name' => $auditor->real_name,
                'published_at' => $product->published_at ?? now(),
            ]);

            ProductAuditLog::query()->create([
                'product_id' => $product->id,
                'store_id' => $product->store_id,
                'submitter_name' => $product->created_by_name,
                'auditor_name' => $auditor->real_name,
                'action' => AuditAction::Approve->value,
                'snapshot_json' => $product->makeAuditSnapshot(),
                'created_at' => now(),
            ]);
            $action->recordDailyPublished($product->store_id);
            $touchedStores[$product->store_id] = true;
        }

        foreach (array_keys($touchedStores) as $storeId) {
            $action->syncStoreOnSaleCount((int) $storeId);
        }

        return $this->ok(['approved_count' => $products->count()], "已批量通过 {$products->count()} 件商品");
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:255'],
        ], [
            'reason.required' => '请填写驳回原因，方便门店知道哪里需要修改',
            'reason.min' => '驳回原因至少写 2 个字，说明清楚问题所在',
            'reason.max' => '驳回原因太长了，请控制在 255 字以内',
        ]);

        $product = Product::query()->withoutGlobalScopes()->findOrFail($id);
        if ($product->status !== ProductStatus::PendingAudit) {
            return $this->fail('只有「待审核」的商品才能驳回，请刷新列表查看最新状态', 422);
        }
        /** @var Admin $auditor */
        $auditor = $request->user();

        $product->update([
            'status' => ProductStatus::Rejected,
            'reject_reason' => trim($data['reason']),
            'audited_at' => now(),
            'audited_by' => $auditor->id,
            'audited_by_name' => $auditor->real_name,
        ]);

        ProductAuditLog::query()->create([
            'product_id' => $product->id,
            'store_id' => $product->store_id,
            'submitter_name' => $product->created_by_name,
            'auditor_name' => $auditor->real_name,
            'action' => AuditAction::Reject->value,
            'reason' => trim($data['reason']),
            'snapshot_json' => $product->makeAuditSnapshot(),
            'created_at' => now(),
        ]);

        return $this->ok($product->fresh(), '已驳回该商品');
    }

    public function forceOffShelf(Request $request, int $id, UpsertProductAction $action): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:255'],
        ], [
            'reason.required' => '请填写强制下架的原因，方便门店整改',
            'reason.min' => '下架原因至少写 2 个字，说明清楚问题所在',
            'reason.max' => '下架原因太长了，请控制在 255 字以内',
        ]);

        $product = Product::query()->withoutGlobalScopes()->findOrFail($id);
        if ($product->status === ProductStatus::Sold) {
            return $this->fail('这件商品已经卖掉了，不能再强制下架', 422);
        }
        /** @var Admin $auditor */
        $auditor = $request->user();

        $product->update([
            'status' => ProductStatus::OffShelf,
            'forced_off_shelf' => true,
            'reject_reason' => trim($data['reason']),
            'audited_at' => now(),
            'audited_by' => $auditor->id,
            'audited_by_name' => $auditor->real_name,
        ]);

        ProductAuditLog::query()->create([
            'product_id' => $product->id,
            'store_id' => $product->store_id,
            'submitter_name' => $product->created_by_name,
            'auditor_name' => $auditor->real_name,
            'action' => AuditAction::ForceOffShelf->value,
            'reason' => trim($data['reason']),
            'snapshot_json' => $product->makeAuditSnapshot(),
            'created_at' => now(),
        ]);

        $action->syncStoreOnSaleCount($product->store_id);

        return $this->ok($product->fresh(), '已强制下架，门店须整改后重新提交审核');
    }

    public function auditLogs(int $id): JsonResponse
    {
        $logs = ProductAuditLog::query()
            ->where('product_id', $id)
            ->orderByDesc('id')
            ->get();

        return $this->ok($logs);
    }
}
