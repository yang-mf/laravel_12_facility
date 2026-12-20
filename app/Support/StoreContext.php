<?php

declare(strict_types=1);

namespace App\Support;

/**
 * 当前请求上下文中的门店 ID（由 EnsureStoreAccount 中间件写入）
 */
final class StoreContext
{
    private static ?int $storeId = null;

    public static function set(?int $storeId): void
    {
        self::$storeId = $storeId;
    }

    public static function id(): ?int
    {
        return self::$storeId;
    }

    public static function clear(): void
    {
        self::$storeId = null;
    }
}
