<?php

declare(strict_types=1);

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Category extends Model
{
    use SoftDeletes;

    public const TREE_CACHE_KEY = 'catalog:tree:active';

    public const VERSION_CACHE_KEY = 'catalog:version';

    protected $table = 'categories';

    protected $fillable = ['parent_id', 'level', 'name', 'icon', 'path', 'sort', 'status'];

    protected $casts = [
        'parent_id' => 'integer',
        'level' => 'integer',
        'sort' => 'integer',
        'status' => 'integer',
    ];

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public static function cacheVersion(): int
    {
        return (int) Cache::rememberForever(self::VERSION_CACHE_KEY, static fn (): int => 1);
    }

    public static function storeTreeCacheKey(int $storeId, ?int $version = null): string
    {
        $v = $version ?? self::cacheVersion();

        return "catalog:store:{$storeId}:active_tree:v{$v}";
    }

    public static function forgetTreeCache(): void
    {
        Cache::forget(self::TREE_CACHE_KEY);
        Cache::forever(self::VERSION_CACHE_KEY, self::cacheVersion() + 1);
    }

    public static function forgetStoreTreeCache(int $storeId): void
    {
        Cache::forget(self::storeTreeCacheKey($storeId));
    }
}
