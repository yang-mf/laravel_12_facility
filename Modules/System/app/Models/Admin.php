<?php

declare(strict_types=1);

namespace Modules\System\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Modules\Store\Models\Store;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

class Admin extends Authenticatable
{
    use HasApiTokens, HasRoles, SoftDeletes;

    protected $table = 'admins';

    protected string $guard_name = 'sanctum';

    protected $fillable = [
        'store_id',
        'username',
        'password',
        'real_name',
        'phone',
        'avatar',
        'member_id',
        'is_store_owner',
        'role_id',
        'status',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'member_id' => 'integer',
        'role_id' => 'integer',
        'is_store_owner' => 'boolean',
        'status' => 'integer',
        'last_login_at' => 'datetime',
        'password' => 'hashed',
    ];

    protected static function booted(): void
    {
        // 硬性规则：登录账号创建后禁止修改
        static::updating(function (Admin $admin): void {
            if ($admin->isDirty('username')) {
                $admin->username = $admin->getOriginal('username');
            }
        });
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function primaryRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function isPlatformAdmin(): bool
    {
        return $this->store_id === null;
    }

    public function toSafeArray(): array
    {
        $role = $this->primaryRole;
        $permissions = $role?->permissions()->pluck('name')->values()->all()
            ?? $this->getAllPermissions()->pluck('name')->values()->all();

        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'username' => $this->username,
            'real_name' => $this->real_name,
            'phone' => $this->phone,
            'avatar' => $this->avatar,
            'is_store_owner' => $this->is_store_owner,
            'role_id' => $this->role_id,
            'role_name' => $role?->display_name ?? $role?->name,
            'role_code' => $role?->name,
            'permissions' => $permissions,
            'status' => $this->status,
            'last_login_at' => $this->last_login_at?->toISOString(),
        ];
    }
}
