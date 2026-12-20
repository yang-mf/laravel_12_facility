<?php

declare(strict_types=1);

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;

class ConditionGrade extends Model
{
    protected $table = 'condition_grades';

    protected $fillable = ['name', 'badge_color', 'sort', 'status'];

    protected $casts = [
        'sort' => 'integer',
        'status' => 'integer',
    ];
}
