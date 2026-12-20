<?php

declare(strict_types=1);

namespace App\Support\Concerns;

use App\Support\Scopes\StoreScope;
use App\Support\StoreContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Store\Models\Store;

trait BelongsToStore
{
    protected static function bootBelongsToStore(): void
    {
        static::addGlobalScope(new StoreScope());

        static::creating(function ($model): void {
            if (empty($model->store_id) && StoreContext::id() !== null) {
                $model->store_id = StoreContext::id();
            }
        });
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }
}
