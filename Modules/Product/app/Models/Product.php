<?php

declare(strict_types=1);

namespace Modules\Product\Models;

use App\Support\Concerns\BelongsToStore;
use App\Support\Enums\DeviceType;
use App\Support\Enums\ProductStatus;
use App\Support\Enums\PublishSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Catalog\Models\ConditionGrade;

class Product extends Model
{
    use BelongsToStore, SoftDeletes;

    protected $table = 'products';

    protected $fillable = [
        'store_id',
        'spu_code',
        'imei',
        'imei_last4',
        'active_imei_key',
        'title',
        'subtitle',
        'category_l1_id',
        'category_l2_id',
        'category_l3_id',
        'device_type',
        'condition_grade_id',
        'price_peer',
        'sold_price',
        'cover_image',
        'images',
        'custom_attrs',
        'specs_snapshot',
        'remark',
        'status',
        'forced_off_shelf',
        'reject_reason',
        'has_sensitive_hit',
        'sensitive_keywords',
        'submitted_at',
        'audited_at',
        'audited_by',
        'audited_by_name',
        'publish_source',
        'view_count',
        'contact_click_count',
        'published_at',
        'sold_at',
        'created_by',
        'created_by_name',
        'updated_by',
    ];

    protected $casts = [
        'status' => ProductStatus::class,
        'device_type' => DeviceType::class,
        'publish_source' => PublishSource::class,
        'price_peer' => 'decimal:2',
        'sold_price' => 'decimal:2',
        'images' => 'array',
        'custom_attrs' => 'array',
        'specs_snapshot' => 'array',
        'sensitive_keywords' => 'array',
        'forced_off_shelf' => 'boolean',
        'has_sensitive_hit' => 'boolean',
        'submitted_at' => 'datetime',
        'audited_at' => 'datetime',
        'published_at' => 'datetime',
        'sold_at' => 'datetime',
    ];

    public function attributeValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class, 'product_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ProductAuditLog::class, 'product_id')->orderByDesc('id');
    }

    public function conditionGrade(): BelongsTo
    {
        return $this->belongsTo(ConditionGrade::class, 'condition_grade_id');
    }

    public function maskedImei(): string
    {
        if (strlen($this->imei) <= 7) {
            return $this->imei;
        }
        return '********'.substr($this->imei, -7);
    }

    public function makeAuditSnapshot(): array
    {
        return [
            'title' => $this->title,
            'price_peer' => (string) $this->price_peer,
            'cover_image' => $this->cover_image,
            'imei' => $this->imei,
            'specs_snapshot' => $this->specs_snapshot ?? [],
            'remark' => $this->remark,
        ];
    }
}
