<?php

declare(strict_types=1);

namespace Modules\System\Http\Controllers;

use App\Support\ApiResponse;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Store\Models\Store;
use Modules\System\Models\Admin;
use Modules\System\Models\Announcement;

class AnnouncementController extends Controller
{
    use ApiResponse;

    // ==================== 总后台接口 ====================

    public function adminIndex(Request $request): JsonResponse
    {
        $query = Announcement::query()
            ->with('store:id,name')
            ->orderByDesc('is_pinned')
            ->orderByDesc('id');

        $scope = (string) $request->query('scope', 'all');
        if ($scope === 'platform') {
            $query->whereNull('store_id');
        } elseif ($scope === 'store') {
            $query->whereNotNull('store_id');
        }

        $storeId = $request->query('store_id');
        if ($storeId !== null && $storeId !== '' && is_numeric($storeId)) {
            $query->where('store_id', (int) $storeId);
        }

        $status = $request->query('status');
        if ($status !== null && $status !== '' && is_numeric($status)) {
            $query->where('status', (int) $status);
        }

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '' && $keyword !== 'undefined' && $keyword !== 'null') {
            $query->where('title', 'like', "%{$keyword}%");
        }

        $paginator = $query->paginate(min(max((int) $request->query('per_page', 20), 1), 100));

        return $this->paginated($paginator);
    }

    public function adminStore(Request $request): JsonResponse
    {
        $data = $this->validatePayload($request);
        /** @var Admin $operator */
        $operator = $request->user();

        $notice = Announcement::query()->create([
            ...$data,
            'store_id' => null,
            'created_by' => $operator->id,
            'created_by_name' => $operator->real_name,
        ]);

        return $this->ok($notice->fresh('store:id,name'), '平台公告已发布');
    }

    public function adminUpdate(Request $request, int $id): JsonResponse
    {
        $notice = Announcement::query()->findOrFail($id);
        $data = $this->validatePayload($request, true);
        $notice->update($data);

        return $this->ok($notice->fresh('store:id,name'), '公告已更新');
    }

    public function adminDestroy(int $id): JsonResponse
    {
        $notice = Announcement::query()->findOrFail($id);
        $notice->delete();

        return $this->ok(null, '公告已删除');
    }

    // ==================== 门店端接口（严格锁定当前门店） ====================

    public function storeIndex(Request $request): JsonResponse
    {
        $storeId = StoreContext::id();
        $query = Announcement::query()
            ->where('store_id', $storeId)
            ->orderByDesc('is_pinned')
            ->orderByDesc('id');

        $status = $request->query('status');
        if ($status !== null && $status !== '' && is_numeric($status)) {
            $query->where('status', (int) $status);
        }

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '' && $keyword !== 'undefined' && $keyword !== 'null') {
            $query->where('title', 'like', "%{$keyword}%");
        }

        $paginator = $query->paginate(min(max((int) $request->query('per_page', 20), 1), 100));

        return $this->paginated($paginator);
    }

    public function storeStore(Request $request): JsonResponse
    {
        $data = $this->validatePayload($request);
        /** @var Admin $operator */
        $operator = $request->user();

        $notice = Announcement::query()->create([
            ...$data,
            'store_id' => StoreContext::id(),
            'created_by' => $operator->id,
            'created_by_name' => $operator->real_name,
        ]);

        return $this->ok($notice->fresh(), '本店公告已发布');
    }

    public function storeUpdate(Request $request, int $id): JsonResponse
    {
        $notice = Announcement::query()
            ->where('store_id', StoreContext::id())
            ->findOrFail($id);

        $data = $this->validatePayload($request, true);
        $notice->update($data);

        return $this->ok($notice->fresh(), '本店公告已更新');
    }

    public function storeDestroy(int $id): JsonResponse
    {
        $notice = Announcement::query()
            ->where('store_id', StoreContext::id())
            ->findOrFail($id);

        $notice->delete();

        return $this->ok(null, '本店公告已删除');
    }

    // ==================== 小程序公开只读接口 ====================

    public function publicIndex(Request $request, int $storeId): JsonResponse
    {
        $store = Store::query()->where('status', 1)->find($storeId);
        if (! $store || $store->isExpired()) {
            return $this->ok([], 'ok', [
                'page' => 1,
                'per_page' => 20,
                'total' => 0,
                'last_page' => 1,
            ]);
        }

        $paginator = Announcement::query()
            ->with('store:id,name')
            ->active()
            ->visibleToStore($storeId)
            ->orderByDesc('is_pinned')
            ->orderByDesc('id')
            ->paginate(min(max((int) $request->query('per_page', 20), 1), 50));

        $items = collect($paginator->items())
            ->map(fn (Announcement $a) => $a->toPublicArray())
            ->all();

        return $this->paginated($paginator, $items);
    }

    public function publicShow(Request $request, int $id): JsonResponse
    {
        $notice = Announcement::query()
            ->with('store:id,name')
            ->active()
            ->findOrFail($id);

        if ($notice->store_id !== null) {
            $rawStoreId = $request->query('store_id');
            $storeId = is_numeric($rawStoreId) ? (int) $rawStoreId : 0;
            if ($storeId !== $notice->store_id) {
                return $this->fail('这条公告已过期或被删除，请返回列表刷新看看最新消息', 404);
            }
        }

        return $this->ok($notice->toPublicArray());
    }

    private function validatePayload(Request $request, bool $isUpdate = false): array
    {
        $data = $request->validate([
            'title' => [$isUpdate ? 'sometimes' : 'required', 'string', 'max:120'],
            'content' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'string', 'max:500'],
            'is_pinned' => ['nullable', 'boolean'],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date'],
            'status' => ['nullable', 'in:0,1'],
        ], [
            'title.required' => '请填写公告标题',
            'title.max' => '公告标题太长了，请精简到 120 字以内',
            'content.max' => '公告正文太长了，请控制在 5000 字以内',
            'start_at.date' => '开始时间格式不对，请重新点击选择日期',
            'end_at.date' => '结束时间格式不对，请重新点击选择日期',
        ]);

        foreach (['content', 'image', 'start_at', 'end_at'] as $field) {
            if (array_key_exists($field, $data)) {
                $val = $data[$field];
                $data[$field] = ($val === null || trim((string) $val) === '') ? null : trim((string) $val);
            }
        }

        if (! empty($data['start_at']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $data['start_at'])) {
            $data['start_at'] = $data['start_at'].' 00:00:00';
        }
        if (! empty($data['end_at']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $data['end_at'])) {
            $data['end_at'] = $data['end_at'].' 23:59:59';
        }

        if (! empty($data['start_at']) && ! empty($data['end_at'])) {
            if (strtotime((string) $data['end_at']) < strtotime((string) $data['start_at'])) {
                abort(response()->json([
                    'code' => 422,
                    'message' => '结束时间不能早于开始时间',
                    'data' => null,
                ], 422));
            }
        }

        if (array_key_exists('title', $data)) {
            $data['title'] = trim((string) $data['title']);
        }
        if (array_key_exists('is_pinned', $data)) {
            $data['is_pinned'] = (bool) $data['is_pinned'];
        }
        if (array_key_exists('status', $data)) {
            $data['status'] = (int) $data['status'];
        }

        return $data;
    }
}
