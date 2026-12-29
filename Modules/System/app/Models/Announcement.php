<?php

declare(strict_types=1);

namespace Modules\System\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Store\Models\Store;

class Announcement extends Model
{
    use SoftDeletes;

    protected $table = 'announcements';

    protected $fillable = [
        'store_id',
        'title',
        'content',
        'image',
        'is_pinned',
        'start_at',
        'end_at',
        'status',
        'created_by',
        'created_by_name',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'is_pinned' => 'boolean',
        'status' => 'integer',
        'start_at' => 'datetime',
        'end_at' => 'datetime',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('status', 1)
            ->where(fn (Builder $q) => $q->whereNull('start_at')->orWhere('start_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('end_at')->orWhere('end_at', '>=', $now));
    }

    public function scopeVisibleToStore(Builder $query, int $storeId): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('store_id')->orWhere('store_id', $storeId));
    }

    public function toPublicArray(): array
    {
        $content = trim((string) ($this->content ?? ''));
        $image = trim((string) ($this->image ?? ''));

        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'scope' => $this->store_id === null ? 'platform' : 'store',
            'store_name' => $this->store?->name ?? '',
            'title' => $this->title,
            'content' => $content !== '' ? $content : null,
            'image' => $image !== '' ? $image : null,
            'is_pinned' => (bool) $this->is_pinned,
            'start_at' => $this->start_at?->format('Y-m-d H:i'),
            'end_at' => $this->end_at?->format('Y-m-d H:i'),
            'created_at' => $this->created_at?->format('Y-m-d H:i'),
        ];
    }
}
