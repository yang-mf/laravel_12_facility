<?php

declare(strict_types=1);

namespace Modules\Store\Actions;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Store\Models\Store;
use Modules\System\Models\Admin;
use Spatie\Permission\Models\Role;

class CreateStoreAction
{
    public function execute(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $expiresAt = null;
            if (! empty($payload['is_permanent'])) {
                $expiresAt = null;
            } elseif (! empty($payload['expires_at'])) {
                $expiresAt = Carbon::parse($payload['expires_at'])->endOfDay();
            } elseif (isset($payload['valid_days']) && (int) $payload['valid_days'] > 0) {
                $expiresAt = now()->addDays((int) $payload['valid_days'])->endOfDay();
            } else {
                $expiresAt = now()->addDays(365)->endOfDay();
            }

            $store = Store::query()->create([
                'code' => strtoupper(trim($payload['code'])),
                'name' => trim($payload['name']),
                'logo' => $payload['logo'] ?? null,
                'contact_name' => trim($payload['contact_name'] ?? ''),
                'contact_phone' => trim($payload['contact_phone']),
                'contact_wechat' => trim($payload['contact_wechat'] ?? ''),
                'province' => trim($payload['province'] ?? ''),
                'city' => trim($payload['city'] ?? ''),
                'district' => trim($payload['district'] ?? ''),
                'address' => trim($payload['address'] ?? ''),
                'latitude' => $payload['latitude'] ?? null,
                'longitude' => $payload['longitude'] ?? null,
                'business_hours' => trim($payload['business_hours'] ?? '10:00-21:00'),
                'watermark_enabled' => (bool) ($payload['watermark_enabled'] ?? false),
                'watermark_text' => trim($payload['watermark_text'] ?? $payload['name']),
                'skip_audit' => (bool) ($payload['skip_audit'] ?? false),
                'expires_at' => $expiresAt,
                'status' => 1,
            ]);

            $ownerRole = Role::query()
                ->where('guard_name', 'sanctum')
                ->where('name', 'store_owner')
                ->firstOrFail();

            $owner = Admin::query()->create([
                'store_id' => $store->id,
                'username' => trim($payload['owner_username']),
                'password' => $payload['owner_password'],
                'real_name' => trim($payload['owner_real_name'] ?? ($payload['contact_name'] ?: $payload['name'].'店长')),
                'phone' => trim($payload['contact_phone']),
                'is_store_owner' => true,
                'role_id' => $ownerRole->id,
                'status' => 1,
            ]);
            $owner->syncRoles([$ownerRole->name]);

            return [
                'store' => $store->fresh(),
                'owner' => $owner->fresh('primaryRole.permissions'),
            ];
        });
    }
}
