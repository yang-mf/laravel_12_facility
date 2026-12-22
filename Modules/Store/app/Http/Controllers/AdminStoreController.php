<?php

declare(strict_types=1);

namespace Modules\Store\Http\Controllers;

use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Product\Models\Product;
use Modules\Store\Actions\CreateStoreAction;
use Modules\Store\Models\Store;
use Modules\System\Models\Admin;

class AdminStoreController extends Controller
{
    use ApiResponse;

    public function index(): JsonResponse
    {
        $stores = Store::query()->with('owner')->orderByDesc('id')->get();

        $counts = Product::query()
            ->withoutGlobalScopes()
            ->selectRaw('store_id, status, COUNT(*) as cnt')
            ->groupBy('store_id', 'status')
            ->toBase()
            ->get()
            ->groupBy('store_id');

        $list = $stores->map(function (Store $s) use ($counts): array {
            $storeCounts = $counts->get($s->id, collect())->pluck('cnt', 'status');

            return array_merge($s->toPublicArray(), [
                'owner_id' => $s->owner?->id,
                'owner_username' => $s->owner?->username,
                'owner_name' => $s->owner?->real_name,
                'stats' => [
                    'on_sale' => (int) ($storeCounts[2] ?? 0),
                    'pending_audit' => (int) ($storeCounts[1] ?? 0),
                    'rejected' => (int) ($storeCounts[3] ?? 0),
                ],
            ]);
        });

        return $this->ok($list);
    }

    public function store(Request $request, CreateStoreAction $action): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('stores', 'code')],
            'name' => ['required', 'string', 'max:100'],
            'logo' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:50'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'contact_wechat' => ['nullable', 'string', 'max:64'],
            'province' => ['nullable', 'string', 'max:50'],
            'city' => ['nullable', 'string', 'max:50'],
            'district' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'business_hours' => ['nullable', 'string', 'max:100'],
            'watermark_enabled' => ['nullable', 'boolean'],
            'watermark_text' => ['nullable', 'string', 'max:50'],
            'skip_audit' => ['nullable', 'boolean'],
            'is_permanent' => ['nullable', 'boolean'],
            'valid_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'expires_at' => ['nullable', 'date'],
            'owner_username' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[a-zA-Z0-9_.-]+$/', Rule::unique('admins', 'username')],
            'owner_password' => ['required', 'string', 'min:6', 'max:64'],
            'owner_real_name' => ['nullable', 'string', 'max:50'],
        ]);

        $result = $action->execute($data);

        return $this->ok([
            'store' => $result['store']->toPublicArray(),
            'owner' => $result['owner']->toSafeArray(),
        ], '门店与店长账号创建成功');
    }

    public function update(Request $request, Store $store): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'logo' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:50'],
            'contact_phone' => ['sometimes', 'required', 'string', 'max:30'],
            'contact_wechat' => ['nullable', 'string', 'max:64'],
            'province' => ['nullable', 'string', 'max:50'],
            'city' => ['nullable', 'string', 'max:50'],
            'district' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'business_hours' => ['nullable', 'string', 'max:100'],
            'watermark_enabled' => ['nullable', 'boolean'],
            'watermark_text' => ['nullable', 'string', 'max:50'],
            'skip_audit' => ['nullable', 'boolean'],
        ]);

        // 严禁修改门店编码
        unset($data['code']);

        // 防止 Laravel ConvertEmptyStringsToNull 将 NOT NULL DEFAULT '' 列写成 null
        foreach (['province', 'city', 'district', 'address', 'watermark_text', 'business_hours'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                $data[$field] = $field === 'business_hours' ? '10:00-21:00' : '';
            }
        }

        $store->update($data);

        if (! empty($data['contact_name'])) {
            Admin::query()
                ->where('store_id', $store->id)
                ->where('is_store_owner', true)
                ->update(['real_name' => trim($data['contact_name'])]);
        }

        return $this->ok($store->fresh()->toPublicArray(), "门店「{$store->name}」资料已更新");
    }

    public function updateStatus(Request $request, Store $store): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:0,1'],
        ]);

        $store->update(['status' => (int) $data['status']]);

        return $this->ok(
            $store->fresh()->toPublicArray(),
            (int) $data['status'] === 1 ? "门店「{$store->name}」已启用" : "门店「{$store->name}」已禁用"
        );
    }

    public function updateExpiry(Request $request, Store $store): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:extend_days,set_date,permanent,expire_now'],
            'days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'expires_at' => ['required_if:mode,set_date', 'nullable', 'date'],
        ]);

        $newExpiresAt = match ($data['mode']) {
            'extend_days' => ($store->expires_at && $store->expires_at->isFuture() ? $store->expires_at->copy() : now())
                ->addDays((int) ($data['days'] ?? 30))
                ->endOfDay(),
            'set_date' => Carbon::parse($data['expires_at'])->endOfDay(),
            'permanent' => null,
            'expire_now' => now()->subMinute(),
        };

        $store->update(['expires_at' => $newExpiresAt]);

        return $this->ok($store->fresh()->toPublicArray(), '门店有效期已更新');
    }
}
