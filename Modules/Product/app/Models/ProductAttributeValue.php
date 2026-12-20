<?php

declare(strict_types=1);

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;

class ProductAttributeValue extends Model
{
    protected $table = 'product_attribute_values';

    protected $fillable = ['product_id', 'attribute_id', 'option_id', 'value_text', 'value_number'];

    protected $casts = [
        'product_id' => 'integer',
        'attribute_id' => 'integer',
        'option_id' => 'integer',
        'value_number' => 'decimal:2',
    ];
}
