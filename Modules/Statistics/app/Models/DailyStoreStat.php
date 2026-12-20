<?php

declare(strict_types=1);

namespace Modules\Statistics\Models;

use Illuminate\Database\Eloquent\Model;

class DailyStoreStat extends Model
{
    protected $table = 'daily_store_stats';

    protected $fillable = [
        'stat_date',
        'store_id',
        'published_count',
        'sold_count',
        'sold_amount',
        'audit_reject_count',
        'on_sale_count_end',
        'on_sale_amount_end',
        'view_count',
        'call_or_copy_count',
        'nav_click_count',
        'cart_prompt_count',
    ];

    protected $casts = [
        'stat_date' => 'date:Y-m-d',
        'sold_amount' => 'decimal:2',
        'on_sale_amount_end' => 'decimal:2',
    ];
}
