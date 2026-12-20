<?php

declare(strict_types=1);

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CategoryAttribute extends Model
{
    protected $table = 'category_attributes';

    protected $fillable = [
        'category_id',
        'name',
        'code',
        'input_type',
        'unit',
        'is_required',
        'is_filterable',
        'is_card_highlight',
        'is_detail_visible',
        'sort',
        'status',
    ];

    protected $casts = [
        'category_id' => 'integer',
        'is_required' => 'boolean',
        'is_filterable' => 'boolean',
        'is_card_highlight' => 'boolean',
        'is_detail_visible' => 'boolean',
        'sort' => 'integer',
        'status' => 'integer',
    ];

    public function options(): HasMany
    {
        return $this->hasMany(CategoryAttributeOption::class, 'attribute_id')->orderBy('sort')->orderBy('id');
    }
}
