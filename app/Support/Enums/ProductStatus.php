<?php

declare(strict_types=1);

namespace App\Support\Enums;

enum ProductStatus: int
{
    case Draft = 0;         // 草稿
    case PendingAudit = 1;  // 待审核
    case OnSale = 2;        // 在售
    case Rejected = 3;      // 审核驳回
    case Sold = 4;          // 已售
    case OffShelf = 5;      // 已下架

    public function label(): string
    {
        return match ($this) {
            self::Draft => '草稿',
            self::PendingAudit => '待审核',
            self::OnSale => '在售',
            self::Rejected => '审核驳回',
            self::Sold => '已售',
            self::OffShelf => '已下架',
        };
    }

    /**
     * 占用 active_imei_key 的状态（已售状态释放唯一键，支持二次回收重录）
     */
    public function locksImei(): bool
    {
        return $this !== self::Sold;
    }
}
