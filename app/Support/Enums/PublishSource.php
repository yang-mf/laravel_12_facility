<?php

declare(strict_types=1);

namespace App\Support\Enums;

enum PublishSource: int
{
    case PcAdmin = 1;          // PC 门店后台
    case MiniAppWorkbench = 2; // 小程序工作台

    public function label(): string
    {
        return match ($this) {
            self::PcAdmin => 'PC后台',
            self::MiniAppWorkbench => '小程序工作台',
        };
    }
}
