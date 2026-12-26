<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $phone = DB::table('categories')
            ->where('level', 1)
            ->where('name', '手机')
            ->orderBy('id')
            ->first();

        if (! $phone) {
            return;
        }

        $categoryId = (int) $phone->id;

        // 若已有旧的 color 属性且尚无 color_family，则原地升级为 color_family，避免断开已有商品关联
        $hasColorFamily = DB::table('category_attributes')
            ->where('category_id', $categoryId)
            ->where('code', 'color_family')
            ->exists();

        if (! $hasColorFamily) {
            $legacyColor = DB::table('category_attributes')
                ->where('category_id', $categoryId)
                ->where('code', 'color')
                ->first();

            if ($legacyColor) {
                DB::table('category_attributes')
                    ->where('id', $legacyColor->id)
                    ->update([
                        'code' => 'color_family',
                        'name' => '基础色系',
                        'input_type' => 'select',
                        'is_required' => 1,
                        'is_filterable' => 1,
                        'sort' => 3,
                        'status' => 1,
                        'updated_at' => $now,
                    ]);
            }
        }

        $specs = [
            ['code' => 'battery_health', 'name' => '电池健康', 'input_type' => 'number', 'unit' => '%', 'is_required' => 1, 'is_filterable' => 0, 'is_card_highlight' => 1, 'sort' => 1, 'options' => []],
            ['code' => 'storage', 'name' => '内存', 'input_type' => 'select', 'unit' => '', 'is_required' => 1, 'is_filterable' => 1, 'is_card_highlight' => 0, 'sort' => 2, 'options' => ['64G', '128G', '256G', '512G', '1T', '2T']],
            ['code' => 'color_family', 'name' => '基础色系', 'input_type' => 'select', 'unit' => '', 'is_required' => 1, 'is_filterable' => 1, 'is_card_highlight' => 0, 'sort' => 3, 'options' => ['黑色', '白色', '银灰', '金', '蓝', '绿', '紫', '粉', '红', '橙', '棕', '钛金属或原色', '其他']],
            ['code' => 'color_name', 'name' => '官方颜色名', 'input_type' => 'text', 'unit' => '', 'is_required' => 0, 'is_filterable' => 0, 'is_card_highlight' => 0, 'sort' => 4, 'options' => []],
            ['code' => 'channel', 'name' => '购买渠道', 'input_type' => 'select', 'unit' => '', 'is_required' => 1, 'is_filterable' => 1, 'is_card_highlight' => 0, 'sort' => 5, 'options' => ['国行', '港版', '澳门版', '台版', '美版', '日版', '韩版', '欧版(国际版)', '其他']],
            ['code' => 'sub_model', 'name' => '小型号', 'input_type' => 'text', 'unit' => '', 'is_required' => 0, 'is_filterable' => 0, 'is_card_highlight' => 0, 'sort' => 6, 'options' => []],
            ['code' => 'os_version', 'name' => '系统版本', 'input_type' => 'text', 'unit' => '', 'is_required' => 0, 'is_filterable' => 0, 'is_card_highlight' => 0, 'sort' => 7, 'options' => []],
            ['code' => 'warranty', 'name' => '店保', 'input_type' => 'select', 'unit' => '', 'is_required' => 1, 'is_filterable' => 1, 'is_card_highlight' => 0, 'sort' => 8, 'options' => ['7天', '15天', '30天', '90天', '180天', '1年', '原厂在保', '过保']],
            ['code' => 'cycle_count', 'name' => '电池循环次数', 'input_type' => 'number', 'unit' => '次', 'is_required' => 0, 'is_filterable' => 0, 'is_card_highlight' => 0, 'sort' => 9, 'options' => []],
        ];

        foreach ($specs as $spec) {
            $attr = DB::table('category_attributes')
                ->where('category_id', $categoryId)
                ->where('code', $spec['code'])
                ->first();

            if ($attr) {
                $attrId = (int) $attr->id;
                DB::table('category_attributes')
                    ->where('id', $attrId)
                    ->update([
                        'name' => $spec['name'],
                        'input_type' => $spec['input_type'],
                        'unit' => $spec['unit'],
                        'is_required' => $spec['is_required'],
                        'is_filterable' => $spec['is_filterable'],
                        'is_card_highlight' => $spec['is_card_highlight'],
                        'is_detail_visible' => 1,
                        'sort' => $spec['sort'],
                        'status' => 1,
                        'updated_at' => $now,
                    ]);
            } else {
                $attrId = (int) DB::table('category_attributes')->insertGetId([
                    'category_id' => $categoryId,
                    'code' => $spec['code'],
                    'name' => $spec['name'],
                    'input_type' => $spec['input_type'],
                    'unit' => $spec['unit'],
                    'is_required' => $spec['is_required'],
                    'is_filterable' => $spec['is_filterable'],
                    'is_card_highlight' => $spec['is_card_highlight'],
                    'is_detail_visible' => 1,
                    'sort' => $spec['sort'],
                    'status' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($spec['input_type'] !== 'select' || $spec['options'] === []) {
                continue;
            }

            $desiredLabels = $spec['options'];
            foreach ($desiredLabels as $idx => $label) {
                $existingOpt = DB::table('category_attribute_options')
                    ->where('attribute_id', $attrId)
                    ->where('label', $label)
                    ->first();

                if ($existingOpt) {
                    DB::table('category_attribute_options')
                        ->where('id', $existingOpt->id)
                        ->update([
                            'sort' => $idx + 1,
                            'status' => 1,
                            'updated_at' => $now,
                        ]);
                } else {
                    DB::table('category_attribute_options')->insert([
                        'attribute_id' => $attrId,
                        'label' => $label,
                        'sort' => $idx + 1,
                        'status' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            // 对不在新列表里的旧选项：有商品引用则停用保留历史显示，无引用则删除
            $obsoleteOpts = DB::table('category_attribute_options')
                ->where('attribute_id', $attrId)
                ->whereNotIn('label', $desiredLabels)
                ->get();

            foreach ($obsoleteOpts as $opt) {
                $inUse = DB::table('product_attribute_values')
                    ->where('option_id', $opt->id)
                    ->exists();

                if ($inUse) {
                    DB::table('category_attribute_options')
                        ->where('id', $opt->id)
                        ->update(['status' => 0, 'sort' => 999, 'updated_at' => $now]);
                } else {
                    DB::table('category_attribute_options')
                        ->where('id', $opt->id)
                        ->delete();
                }
            }
        }
    }

    public function down(): void
    {
        // 规格字典变更不回滚，避免误删已录入商品关联的选项
    }
};
