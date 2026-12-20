<?php

declare(strict_types=1);

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;

class CategoryAttributeOption extends Model
{
    protected $table = 'category_attribute_options';

    protected $fillable = ['attribute_id', 'label', 'sort', 'status'];

    protected $casts = [
        'attribute_id' => 'integer',
        'sort' => 'integer',
        'status' => 'integer',
    ];
}
