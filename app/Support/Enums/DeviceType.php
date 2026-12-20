<?php

declare(strict_types=1);

namespace App\Support\Enums;

enum DeviceType: int
{
    case SecondHand = 1; // 二手
    case BrandNew = 2;   // 新机

    public function label(): string
    {
        return match ($this) {
            self::SecondHand => '二手',
            self::BrandNew => '新机',
        };
    }
}
