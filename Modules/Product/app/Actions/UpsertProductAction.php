<?php

declare(strict_types=1);

namespace Modules\Product\Actions;

use App\Support\Enums\AuditAction;
use App\Support\Enums\ProductStatus;
use App\Support\StoreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryAttribute;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductAuditLog;
use Modules\Statistics\Models\DailyStoreStat;
use Modules\Store\Models\Store;
use Modules\System\Models\Admin;
use Modules\System\Models\SystemConfig;

/**
 * 双端（PC 门店后台 / 小程序门店工作台）共用商品新增与编辑核心用例
 */
class UpsertProductAction
{
    public function execute(array $data, Admin $operator, ?Product $existing = null, bool $canEditCost = false): Product
    {
        $storeId = StoreContext::id() ?? (int) $operator->store_id;
        $store = Store::query()->findOrFail($storeId);

        if ($existing && $existing->status === ProductStatus::Sold) {
            throw ValidationException::withMessages([
                'status' => '这件商品已经卖掉了，不能再编辑；如果是二次回收，请扫码或输入串号重新录入',
            ]);
        }

        // 1. 强校验三级分类归属链
        $l1 = Category::query()->find($data['category_l1_id']);
        $l2 = Category::query()->find($data['category_l2_id']);
        $l3 = Category::query()->find($data['category_l3_id']);

        if (! $l1 || ! $l2 || ! $l3 || $l1->level !== 1 || $l2->parent_id !== $l1->id || $l3->parent_id !== $l2->id) {
            throw ValidationException::withMessages([
                'category_l3_id' => '所选的品类、品牌和型号不匹配，请重新依次选择后再保存',
            ]);
        }

        // 2. 校验一物一码（编辑时锁定原 IMEI，严禁修改）
        $imei = $existing ? $existing->imei : trim((string) $data['imei']);
        $activeKey = "{$storeId}:{$imei}";
        $dup = Product::query()
            ->where('active_imei_key', $activeKey)
            ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
            ->exists();
        if ($dup) {
            throw ValidationException::withMessages([
                'imei' => "本店已经有相同串号（{$imei}）的商品在库了，不能重复录入，请在商品列表找到它直接编辑",
            ]);
        }

        // 3. 构建动态属性快照 + 末尾追加门店自定义特殊属性
        $built = $this->buildSpecsSnapshot(
            (int) $l1->id,
            $data['attribute_values'] ?? [],
            $data['custom_attrs'] ?? []
        );

        // 4. 自动拼接推荐标题（留空时，官方颜色名优先于基础色系）
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            $parts = [$l3->name];
            $specByCode = [];
            foreach ($built['specs_snapshot'] as $spec) {
                if (! ($spec['isCustom'] ?? false)) {
                    $specByCode[$spec['code']] = $spec['value'];
                }
            }
            $storage = $specByCode['storage'] ?? $specByCode['tab_storage'] ?? $specByCode['watch_size'] ?? '';
            $color = $specByCode['color_name'] ?? $specByCode['color_family'] ?? $specByCode['color'] ?? $specByCode['tab_color'] ?? '';
            $channel = $specByCode['channel'] ?? '';
            foreach ([$storage, $color, $channel] as $val) {
                if (trim((string) $val) !== '') {
                    $parts[] = trim((string) $val);
                }
            }
            $title = implode(' ', $parts);
        }

        $images = array_values(array_filter(array_map('strval', $data['images'] ?? [])));
        if ($images === []) {
            throw ValidationException::withMessages([
                'images' => '请至少上传 1 张商品实拍图（第一张会自动设为封面）',
            ]);
        }
        $coverImage = $images[0];
        $remark = trim((string) ($data['remark'] ?? ''));

        // 5. 敏感词预检（含标题、备注与门店自定义特殊属性）
        $customText = implode(' ', array_map(
            fn (array $item): string => $item['name'].' '.$item['value'],
            $built['clean_custom_attrs']
        ));
        $sensitiveKeywords = SystemConfig::detectSensitiveKeywords("{$title} {$remark} {$customText}");
        $hasSensitiveHit = $sensitiveKeywords !== [];

        // 6. 审核状态决策（门店严禁绕过审核直改在售）
        $submitAudit = (bool) ($data['submit_audit'] ?? false);
        $auditEnabled = (bool) SystemConfig::getValue('product_audit_enabled', true);
        $auditOnPriceChange = (bool) SystemConfig::getValue('audit_required_on_price_change', false);
        $canSkipAudit = ! $auditEnabled || $store->skip_audit;
        $formattedPeerPrice = number_format((float) $data['price_peer'], 2, '.', '');

        // 5.5 入库时间校验（默认当前时间，不可大于当前时间）
        if (array_key_exists('stocked_at', $data) && trim((string) ($data['stocked_at'] ?? '')) !== '') {
            try {
                $stockedAt = Carbon::parse((string) $data['stocked_at'], config('app.timezone'));
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'stocked_at' => '入库时间格式不对，请重新点击选择日期和时间',
                ]);
            }
            if ($stockedAt->gt(now()->addMinutes(2))) {
                throw ValidationException::withMessages([
                    'stocked_at' => '入库时间不能晚于现在，请重新选择今天或以前的日期',
                ]);
            }
            if ($stockedAt->gt(now())) {
                $stockedAt = now();
            }
        } elseif ($existing) {
            $stockedAt = $existing->stocked_at ?? $existing->created_at ?? now();
        } else {
            $stockedAt = now();
        }

        // 5.6 成本价格（仅拥有 product:cost 权限且前端传入时才写入，避免无权限账号编辑时覆盖清空）
        $shouldWriteCost = $canEditCost && array_key_exists('cost_price', $data);
        $formattedCostPrice = null;
        if ($shouldWriteCost) {
            $rawCost = $data['cost_price'];
            if ($rawCost === null || trim((string) $rawCost) === '') {
                throw ValidationException::withMessages([
                    'cost_price' => '请填写进货成本价，方便系统统计门店成本和利润',
                ]);
            }
            $formattedCostPrice = number_format((float) $rawCost, 2, '.', '');
        }

        return DB::transaction(function () use (
            $data, $existing, $operator, $store, $storeId, $imei, $activeKey,
            $title, $images, $coverImage, $remark, $built, $sensitiveKeywords,
            $hasSensitiveHit, $submitAudit, $canSkipAudit, $auditOnPriceChange,
            $formattedPeerPrice, $stockedAt, $shouldWriteCost, $formattedCostPrice
        ): Product {
            $previousStatus = $existing?->status;
            $triggeredAutoResubmit = false;

            if ($existing && $previousStatus === ProductStatus::OnSale) {
                $priceChanged = (string) $existing->price_peer !== $formattedPeerPrice;
                $sensitiveChanged = $existing->title !== $title
                    || $existing->remark !== $remark
                    || $existing->cover_image !== $coverImage
                    || ($existing->images ?? []) !== $images
                    || (int) $existing->category_l3_id !== (int) $data['category_l3_id']
                    || ($existing->custom_attrs ?? []) !== $built['clean_custom_attrs']
                    || ($existing->specs_snapshot ?? []) !== $built['specs_snapshot']
                    || ($auditOnPriceChange && $priceChanged);

                if ($sensitiveChanged && ! $canSkipAudit) {
                    $status = ProductStatus::PendingAudit;
                    $triggeredAutoResubmit = true;
                } else {
                    $status = ProductStatus::OnSale;
                }
            } elseif ($submitAudit) {
                $status = $canSkipAudit ? ProductStatus::OnSale : ProductStatus::PendingAudit;
            } else {
                $status = ProductStatus::Draft;
            }

            $attributes = [
                'store_id' => $storeId,
                'imei' => $imei,
                'imei_last4' => substr($imei, -4),
                'active_imei_key' => $status->locksImei() ? $activeKey : null,
                'title' => $title,
                'subtitle' => $built['subtitle'],
                'category_l1_id' => (int) $data['category_l1_id'],
                'category_l2_id' => (int) $data['category_l2_id'],
                'category_l3_id' => (int) $data['category_l3_id'],
                'device_type' => (int) ($data['device_type'] ?? 1),
                'condition_grade_id' => $data['condition_grade_id'] ?? null,
                'price_peer' => number_format((float) $data['price_peer'], 2, '.', ''),
                'stocked_at' => $stockedAt,
                'cover_image' => $coverImage,
                'images' => $images,
                'custom_attrs' => $built['clean_custom_attrs'],
                'specs_snapshot' => $built['specs_snapshot'],
                'remark' => $remark,
                'status' => $status,
                'has_sensitive_hit' => $hasSensitiveHit,
                'sensitive_keywords' => $sensitiveKeywords,
                'publish_source' => (int) ($data['publish_source'] ?? 1),
                'updated_by' => $operator->id,
            ];

            if ($shouldWriteCost) {
                $attributes['cost_price'] = $formattedCostPrice;
            }

            if ($status === ProductStatus::PendingAudit) {
                $attributes['submitted_at'] = now();
                $attributes['reject_reason'] = null;
            } elseif ($status === ProductStatus::OnSale && $previousStatus !== ProductStatus::OnSale) {
                $attributes['published_at'] = now();
                $attributes['audited_at'] = now();
                $attributes['audited_by_name'] = $canSkipAudit ? '免审自动通过' : null;
                $attributes['forced_off_shelf'] = false;
            }

            if ($existing) {
                $existing->update($attributes);
                $product = $existing->fresh();
            } else {
                $attributes['spu_code'] = $store->code.'-'.now()->format('Ymd').random_int(100, 999);
                $attributes['created_by'] = $operator->id;
                $attributes['created_by_name'] = $operator->real_name;
                $product = Product::query()->create($attributes);
            }

            // 同步动态属性值索引表（支撑前台属性多选筛选）
            $product->attributeValues()->delete();
            foreach ($built['index_rows'] as $row) {
                $product->attributeValues()->create($row);
            }

            // 写入审核快照日志
            if ($triggeredAutoResubmit || ($submitAudit && $status === ProductStatus::PendingAudit)) {
                ProductAuditLog::query()->create([
                    'product_id' => $product->id,
                    'store_id' => $storeId,
                    'submitter_name' => $operator->real_name,
                    'action' => $triggeredAutoResubmit
                        ? AuditAction::AutoResubmitOnEdit->value
                        : AuditAction::Submit->value,
                    'reason' => $hasSensitiveHit
                        ? '系统预检命中敏感词：'.implode('、', $sensitiveKeywords)
                        : ($triggeredAutoResubmit ? '在售商品修改敏感信息，系统自动下线并退回重审' : null),
                    'snapshot_json' => $product->makeAuditSnapshot(),
                    'created_at' => now(),
                ]);
            }

            if ($status === ProductStatus::OnSale && $previousStatus !== ProductStatus::OnSale) {
                $this->recordDailyPublished($storeId);
            }

            $this->syncStoreOnSaleCount($storeId);

            return $product;
        });
    }

    public function recordDailyPublished(int $storeId): void
    {
        $stat = DailyStoreStat::query()->firstOrCreate(
            ['stat_date' => now()->toDateString(), 'store_id' => $storeId]
        );
        $stat->increment('published_count');
    }

    public function recordDailySold(int $storeId, ?float $soldPrice): void
    {
        $stat = DailyStoreStat::query()->firstOrCreate(
            ['stat_date' => now()->toDateString(), 'store_id' => $storeId]
        );
        $stat->increment('sold_count');
        if ($soldPrice !== null && $soldPrice > 0) {
            $stat->increment('sold_amount', $soldPrice);
        }
    }

    public function syncStoreOnSaleCount(int $storeId): void
    {
        $count = Product::query()
            ->withoutGlobalScopes()
            ->where('store_id', $storeId)
            ->where('status', ProductStatus::OnSale->value)
            ->count();

        Store::query()->whereKey($storeId)->update(['on_sale_count' => $count]);
        Category::forgetStoreTreeCache($storeId);
    }

    private function buildSpecsSnapshot(int $categoryL1Id, array $attributeValues, array $customAttrs): array
    {
        $templates = CategoryAttribute::query()
            ->with('options')
            ->where('category_id', $categoryL1Id)
            ->where('status', 1)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $valMap = collect($attributeValues)->keyBy('attribute_id');
        $specsSnapshot = [];
        $indexRows = [];
        $subtitle = '';

        foreach ($templates as $tpl) {
            $val = $valMap->get($tpl->id);
            if (! $val) {
                if ($tpl->is_required) {
                    throw ValidationException::withMessages([
                        'attribute_values' => "请先填写必填参数「{$tpl->name}」，再保存提交",
                    ]);
                }
                continue;
            }

            $display = '';
            $optionId = null;
            $valueText = null;
            $valueNumber = null;

            if ($tpl->input_type === 'select' && ! empty($val['option_id'])) {
                $option = $tpl->options->firstWhere('id', (int) $val['option_id']);
                $optionId = $option?->id;
                $display = $option?->label ?? '';
                $valueText = $display;
            } elseif ($tpl->input_type === 'number' && isset($val['value_number']) && $val['value_number'] !== '') {
                $valueNumber = (float) $val['value_number'];
                $display = $val['value_number'].$tpl->unit;
                $valueText = (string) $val['value_number'];
            } elseif (! empty($val['value_text'])) {
                $valueText = trim((string) $val['value_text']);
                $display = $tpl->unit && ! str_ends_with($valueText, $tpl->unit)
                    ? $valueText.$tpl->unit
                    : $valueText;
            }

            if ($display === '') {
                continue;
            }

            $specsSnapshot[] = [
                'attributeId' => $tpl->id,
                'code' => $tpl->code,
                'name' => $tpl->name,
                'value' => $display,
                'optionId' => $optionId,
                'isDetailVisible' => $tpl->is_detail_visible,
                'isCustom' => false,
                'sort' => $tpl->sort,
            ];

            $indexRows[] = [
                'attribute_id' => $tpl->id,
                'option_id' => $optionId,
                'value_text' => $valueText,
                'value_number' => $valueNumber,
            ];

            if ($tpl->is_card_highlight && $subtitle === '') {
                $subtitle = $tpl->name.$display;
            }
        }

        // 门店自定义特殊属性统一排在最后面（sort >= 9000）
        $cleanCustomAttrs = [];
        foreach ($customAttrs as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            $value = trim((string) ($item['value'] ?? ''));
            if ($name !== '' && $value !== '') {
                $cleanCustomAttrs[] = ['name' => $name, 'value' => $value];
            }
        }

        foreach ($cleanCustomAttrs as $idx => $item) {
            $specsSnapshot[] = [
                'attributeId' => 9000 + $idx,
                'code' => "custom_{$idx}",
                'name' => $item['name'],
                'value' => $item['value'],
                'optionId' => null,
                'isDetailVisible' => true,
                'isCustom' => true,
                'sort' => 9000 + $idx,
            ];
        }

        return [
            'specs_snapshot' => $specsSnapshot,
            'subtitle' => $subtitle,
            'clean_custom_attrs' => $cleanCustomAttrs,
            'index_rows' => $indexRows,
        ];
    }
}
