<?php

declare(strict_types=1);

namespace Modules\Store\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Product\Models\Product;
use Modules\System\Models\Admin;

class Store extends Model
{
    use SoftDeletes;

    protected $table = 'stores';

    protected $fillable = [
        'code',
        'name',
        'logo',
        'contact_name',
        'contact_phone',
        'contact_wechat',
        'province',
        'city',
        'district',
        'address',
        'latitude',
        'longitude',
        'business_hours',
        'on_sale_count',
        'watermark_enabled',
        'watermark_text',
        'skip_audit',
        'expires_at',
        'status',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'on_sale_count' => 'integer',
        'watermark_enabled' => 'boolean',
        'skip_audit' => 'boolean',
        'expires_at' => 'datetime',
        'status' => 'integer',
    ];

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function owner(): HasOne
    {
        return $this->hasOne(Admin::class, 'store_id')->where('is_store_owner', true);
    }

    public function staff(): HasMany
    {
        return $this->hasMany(Admin::class, 'store_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'store_id');
    }

    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'logo' => $this->logo,
            'contact_name' => $this->contact_name,
            'contact_phone' => $this->contact_phone,
            'contact_wechat' => $this->contact_wechat,
            'province' => $this->province,
            'city' => $this->city,
            'district' => $this->district,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'business_hours' => $this->business_hours,
            'on_sale_count' => $this->on_sale_count,
            'watermark_enabled' => $this->watermark_enabled,
            'watermark_text' => $this->watermark_text,
            'skip_audit' => $this->skip_audit,
            'expires_at' => $this->expires_at?->toISOString(),
            'is_expired' => $this->isExpired(),
            'remaining_days' => $this->expires_at ? (int) now()->diffInDays($this->expires_at, false) : null,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
