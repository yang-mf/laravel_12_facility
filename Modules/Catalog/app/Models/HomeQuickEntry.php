<?php

declare(strict_types=1);

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;

class HomeQuickEntry extends Model
{
    protected $table = 'home_quick_entries';

    protected $fillable = ['title', 'image', 'accent_bg', 'filter_payload', 'sort', 'status'];

    protected $casts = [
        'filter_payload' => 'array',
        'sort' => 'integer',
        'status' => 'integer',
    ];
}
