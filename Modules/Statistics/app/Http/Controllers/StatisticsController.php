<?php

declare(strict_types=1);

namespace Modules\Statistics\Http\Controllers;

use App\Support\ApiResponse;
use App\Support\Enums\ProductStatus;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Models\Category;
use Modules\Product\Models\Product;
use Modules\Statistics\Models\DailyStoreStat;
use Modules\Store\Models\Store;
use Modules\System\Models\Admin;

class StatisticsController extends Controller
{
    use ApiResponse;

    public function platformOverview(): JsonResponse
    {
        $onSaleQuery = Product::query()->withoutGlobalScopes()->where('status', ProductStatus::OnSale->value);

        $catNames = Category::query()->where('level', 1)->pluck('name', 'id');
        $categoryDistribution = Product::query()
            ->withoutGlobalScopes()
            ->where('status', ProductStatus::OnSale->value)
            ->selectRaw('category_l1_id, COUNT(*) as count, SUM(price_peer) as total_amount')
            ->groupBy('category_l1_id')
            ->get()
            ->map(fn ($r) => [
                'category_id' => $r->category_l1_id,
                'name' => $catNames[$r->category_l1_id] ?? '其他',
                'count' => (int) $r->count,
                'total_amount' => number_format((float) $r->total_amount, 2, '.', ''),
            ]);

        $storeRanking = Store::query()
            ->orderByDesc('on_sale_count')
            ->get()
            ->map(fn (Store $s) => [
                'store_id' => $s->id,
                'name' => $s->name,
                'on_sale_count' => $s->on_sale_count,
                'is_expired' => $s->isExpired(),
            ]);

        $hotModels = DB::table('products')
            ->whereNull('deleted_at')
            ->where('status', ProductStatus::OnSale->value)
            ->selectRaw('category_l3_id, MAX(title) as sample_title, COUNT(*) as count, SUM(view_count) as views, SUM(contact_click_count) as clicks')
            ->groupBy('category_l3_id')
            ->orderByDesc('clicks')
            ->orderByDesc('views')
            ->limit(10)
            ->get();

        return $this->ok([
            'store_count' => Store::query()->where('status', 1)->count(),
            'on_sale_count' => (clone $onSaleQuery)->count(),
            'on_sale_amount' => number_format((float) (clone $onSaleQuery)->sum('price_peer'), 2, '.', ''),
            'pending_audit_count' => Product::query()->withoutGlobalScopes()->where('status', ProductStatus::PendingAudit->value)->count(),
            'sold_count_total' => Product::query()->withoutGlobalScopes()->where('status', ProductStatus::Sold->value)->count(),
            'sold_amount_total' => number_format((float) Product::query()->withoutGlobalScopes()->where('status', ProductStatus::Sold->value)->sum('sold_price'), 2, '.', ''),
            'category_distribution' => $categoryDistribution,
            'store_ranking' => $storeRanking,
            'hot_models' => $hotModels,
            'trends_14d' => DailyStoreStat::query()
                ->selectRaw('stat_date, SUM(published_count) as published_count, SUM(sold_count) as sold_count, SUM(sold_amount) as sold_amount, SUM(view_count) as view_count, SUM(call_or_copy_count) as call_or_copy_count, SUM(nav_click_count) as nav_click_count, SUM(cart_prompt_count) as cart_prompt_count')
                ->where('stat_date', '>=', now()->subDays(13)->toDateString())
                ->groupBy('stat_date')
                ->orderBy('stat_date')
                ->get(),
        ]);
    }

    public function storeOverview(Request $request): JsonResponse
    {
        $storeId = StoreContext::id();
        /** @var Admin|null $operator */
        $operator = $request->user();
        $canViewFinance = $operator instanceof Admin && $this->operatorHasPermission($operator, 'stats:finance');

        $todayStart = now()->startOfDay();
        $monthStart = now()->startOfMonth();
        $trend30Start = now()->subDays(29)->startOfDay();
        $nowDay = now()->startOfDay();

        $soldStatusVal = ProductStatus::Sold->value;
        // 取近 30 天与本月月初的更早者，确保 31 号也能完整统计本月数据，同时历史老数据全部走 SQL 聚合
        $detailCutoff = $monthStart->lt($trend30Start) ? $monthStart : $trend30Start;

        $oldSoldAgg = DB::table('products')
            ->where('store_id', $storeId)
            ->whereNull('deleted_at')
            ->where('status', $soldStatusVal)
            ->where(function ($q) use ($detailCutoff) {
                $q->whereNull('sold_at')->orWhere('sold_at', '<', $detailCutoff);
            })
            ->selectRaw('
                COUNT(*) as cnt,
                COALESCE(SUM(CASE WHEN sold_price IS NOT NULL THEN sold_price ELSE 0 END), 0) as rev_total,
                COALESCE(SUM(CASE WHEN sold_price IS NULL THEN 1 ELSE 0 END), 0) as missing_price,
                COALESCE(SUM(CASE WHEN cost_price IS NULL THEN 1 ELSE 0 END), 0) as missing_cost,
                COALESCE(SUM(CASE WHEN sold_price IS NOT NULL AND cost_price IS NOT NULL THEN 1 ELSE 0 END), 0) as paired_cnt,
                COALESCE(SUM(CASE WHEN sold_price IS NOT NULL AND cost_price IS NOT NULL THEN sold_price ELSE 0 END), 0) as paired_rev,
                COALESCE(SUM(CASE WHEN sold_price IS NOT NULL AND cost_price IS NOT NULL THEN cost_price ELSE 0 END), 0) as paired_cost,
                COALESCE(SUM(CASE WHEN sold_at IS NOT NULL THEN COALESCE(GREATEST(0, DATEDIFF(sold_at, COALESCE(stocked_at, created_at, sold_at))), 0) ELSE 0 END), 0) as turnover_days_sum,
                COALESCE(SUM(CASE WHEN sold_at IS NOT NULL THEN 1 ELSE 0 END), 0) as turnover_cnt
            ')
            ->first();

        $recentProducts = DB::table('products')
            ->where('store_id', $storeId)
            ->whereNull('deleted_at')
            ->where(function ($q) use ($soldStatusVal, $detailCutoff) {
                $q->where('status', '!=', $soldStatusVal)
                    ->orWhere('sold_at', '>=', $detailCutoff)
                    ->orWhereRaw('COALESCE(stocked_at, created_at) >= ?', [$detailCutoff]);
            })
            ->select([
                'id',
                'title',
                'imei',
                'category_l1_id',
                'price_peer',
                'cost_price',
                'sold_price',
                'status',
                'stocked_at',
                'created_at',
                'published_at',
                'sold_at',
            ])
            ->get();

        $catNames = Category::query()->where('level', 1)->pluck('name', 'id');

        $statusCounts = [
            0 => 0,
            1 => 0,
            2 => 0,
            3 => 0,
            4 => (int) ($oldSoldAgg->cnt ?? 0),
            5 => 0,
        ];

        $inStockCount = 0;
        $inStockDaysSum = 0;
        $onSaleAmount = 0.0;
        $soldCountMonth = 0;
        $soldCountToday = 0;

        // 财务汇总变量（仅 canViewFinance 时下发）
        $inventoryCostTotal = 0.0;
        $inventoryCostMissing = 0;
        $onSaleCostTotal = 0.0;
        $onSalePeerWithCost = 0.0;
        $soldRevenueTotal = (float) ($oldSoldAgg->rev_total ?? 0);
        $soldRevenueMonth = 0.0;
        $soldRevenueToday = 0.0;
        $soldRevenuePairedTotal = (float) ($oldSoldAgg->paired_rev ?? 0);
        $soldCostPairedTotal = (float) ($oldSoldAgg->paired_cost ?? 0);
        $soldRevenuePairedMonth = 0.0;
        $soldCostPairedMonth = 0.0;
        $soldPairedCountTotal = (int) ($oldSoldAgg->paired_cnt ?? 0);
        $soldPairedCountMonth = 0;
        $soldProfitToday = 0.0;
        $soldMissingPrice = (int) ($oldSoldAgg->missing_price ?? 0);
        $soldMissingCost = (int) ($oldSoldAgg->missing_cost ?? 0);
        $soldMissingPriceMonth = 0;
        $soldMissingCostMonth = 0;
        $stockedCountMonth = 0;
        $stockedCostMonth = 0.0;
        $turnoverDaysSum = (int) ($oldSoldAgg->turnover_days_sum ?? 0);
        $turnoverCount = (int) ($oldSoldAgg->turnover_cnt ?? 0);

        $agingBuckets = [
            '0_7' => ['key' => '0_7', 'label' => '0-7天', 'count' => 0, 'cost_total' => 0.0, 'peer_total' => 0.0],
            '8_15' => ['key' => '8_15', 'label' => '8-15天', 'count' => 0, 'cost_total' => 0.0, 'peer_total' => 0.0],
            '16_30' => ['key' => '16_30', 'label' => '16-30天', 'count' => 0, 'cost_total' => 0.0, 'peer_total' => 0.0],
            'over_30' => ['key' => 'over_30', 'label' => '30天以上', 'count' => 0, 'cost_total' => 0.0, 'peer_total' => 0.0],
        ];

        $categoryMap = [];
        $stagnantList = [];
        $topCostList = [];

        // 预初始化近 30 天资金趋势桶
        $dailyFinance = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = now()->subDays($i)->toDateString();
            $dailyFinance[$d] = [
                'date' => $d,
                'stocked_count' => 0,
                'stocked_cost' => 0.0,
                'sold_count' => 0,
                'sold_revenue' => 0.0,
                'sold_profit' => 0.0,
            ];
        }

        // 记录已从 oldSoldAgg 计入的记录不重复累计
        foreach ($recentProducts as $row) {
            $status = (int) $row->status;
            $stockedRaw = $row->stocked_at ?? $row->created_at;
            $stockedCarbon = $stockedRaw ? Carbon::parse($stockedRaw) : now();
            $soldCarbon = $row->sold_at ? Carbon::parse($row->sold_at) : null;

            // 若该记录是早于 detailCutoff 的已售商品（仅因近 30 天内入库而被带出），不重复计入 sold 总量，只统计入库投入
            $isOldSoldIncludedOnlyForStock = $status === $soldStatusVal && (! $soldCarbon || $soldCarbon->lt($detailCutoff));
            if ($isOldSoldIncludedOnlyForStock) {
                $costTmp = $row->cost_price !== null ? (float) $row->cost_price : null;
                if ($stockedCarbon->gte($monthStart)) {
                    $stockedCountMonth++;
                    if ($costTmp !== null) {
                        $stockedCostMonth += $costTmp;
                    }
                }
                if ($stockedCarbon->gte($trend30Start)) {
                    $dKey = $stockedCarbon->toDateString();
                    if (isset($dailyFinance[$dKey])) {
                        $dailyFinance[$dKey]['stocked_count']++;
                        if ($costTmp !== null) {
                            $dailyFinance[$dKey]['stocked_cost'] += $costTmp;
                        }
                    }
                }
                continue;
            }

            if (array_key_exists($status, $statusCounts)) {
                $statusCounts[$status]++;
            }

            $peer = (float) $row->price_peer;
            $cost = $row->cost_price !== null ? (float) $row->cost_price : null;
            $soldPrice = $row->sold_price !== null ? (float) $row->sold_price : null;

            // 本月入库投入统计
            if ($stockedCarbon->gte($monthStart)) {
                $stockedCountMonth++;
                if ($cost !== null) {
                    $stockedCostMonth += $cost;
                }
            }

            // 近 30 天入库投入统计
            if ($stockedCarbon->gte($trend30Start)) {
                $dKey = $stockedCarbon->toDateString();
                if (isset($dailyFinance[$dKey])) {
                    $dailyFinance[$dKey]['stocked_count']++;
                    if ($cost !== null) {
                        $dailyFinance[$dKey]['stocked_cost'] += $cost;
                    }
                }
            }

            if ($status === ProductStatus::Sold->value) {
                $isSoldThisMonth = $soldCarbon && $soldCarbon->gte($monthStart);
                $isSoldToday = $soldCarbon && $soldCarbon->gte($todayStart);

                if ($isSoldThisMonth) {
                    $soldCountMonth++;
                }
                if ($isSoldToday) {
                    $soldCountToday++;
                }
                if ($soldCarbon) {
                    $turnoverDaysSum += max(0, (int) $stockedCarbon->copy()->startOfDay()->diffInDays($soldCarbon->copy()->startOfDay(), false));
                    $turnoverCount++;
                }

                if ($soldPrice !== null) {
                    $soldRevenueTotal += $soldPrice;
                    if ($isSoldThisMonth) {
                        $soldRevenueMonth += $soldPrice;
                    }
                    if ($isSoldToday) {
                        $soldRevenueToday += $soldPrice;
                    }
                } else {
                    $soldMissingPrice++;
                    if ($isSoldThisMonth) {
                        $soldMissingPriceMonth++;
                    }
                }

                if ($cost === null) {
                    $soldMissingCost++;
                    if ($isSoldThisMonth) {
                        $soldMissingCostMonth++;
                    }
                }

                if ($soldPrice !== null && $cost !== null) {
                    $soldPairedCountTotal++;
                    $soldRevenuePairedTotal += $soldPrice;
                    $soldCostPairedTotal += $cost;
                    if ($isSoldThisMonth) {
                        $soldPairedCountMonth++;
                        $soldRevenuePairedMonth += $soldPrice;
                        $soldCostPairedMonth += $cost;
                    }
                    if ($isSoldToday) {
                        $soldProfitToday += ($soldPrice - $cost);
                    }
                }

                if ($soldCarbon && $soldCarbon->gte($trend30Start)) {
                    $dKey = $soldCarbon->toDateString();
                    if (isset($dailyFinance[$dKey])) {
                        $dailyFinance[$dKey]['sold_count']++;
                        if ($soldPrice !== null) {
                            $dailyFinance[$dKey]['sold_revenue'] += $soldPrice;
                        }
                        if ($soldPrice !== null && $cost !== null) {
                            $dailyFinance[$dKey]['sold_profit'] += ($soldPrice - $cost);
                        }
                    }
                }

                continue;
            }

            // 在库商品（草稿/待审/在售/驳回/下架）
            $inStockCount++;
            $stockDays = max(0, (int) $stockedCarbon->copy()->startOfDay()->diffInDays($nowDay, false));
            $inStockDaysSum += $stockDays;

            if ($status === ProductStatus::OnSale->value) {
                $onSaleAmount += $peer;
                if ($cost !== null) {
                    $onSaleCostTotal += $cost;
                    $onSalePeerWithCost += $peer;
                }
            }

            if ($cost !== null) {
                $inventoryCostTotal += $cost;
            } else {
                $inventoryCostMissing++;
            }

            $bucketKey = match (true) {
                $stockDays <= 7 => '0_7',
                $stockDays <= 15 => '8_15',
                $stockDays <= 30 => '16_30',
                default => 'over_30',
            };
            $agingBuckets[$bucketKey]['count']++;
            $agingBuckets[$bucketKey]['peer_total'] += $peer;
            if ($cost !== null) {
                $agingBuckets[$bucketKey]['cost_total'] += $cost;
            }

            $l1Id = (int) $row->category_l1_id;
            if (! isset($categoryMap[$l1Id])) {
                $categoryMap[$l1Id] = [
                    'category_id' => $l1Id,
                    'name' => $catNames[$l1Id] ?? '其他',
                    'count' => 0,
                    'cost_total' => 0.0,
                    'peer_total' => 0.0,
                ];
            }
            $categoryMap[$l1Id]['count']++;
            $categoryMap[$l1Id]['peer_total'] += $peer;
            if ($cost !== null) {
                $categoryMap[$l1Id]['cost_total'] += $cost;
            }

            if ($stockDays > 30) {
                $item = [
                    'id' => (int) $row->id,
                    'title' => $row->title,
                    'imei' => $row->imei,
                    'status' => $status,
                    'price_peer' => number_format($peer, 2, '.', ''),
                    'stocked_at' => $stockedCarbon->format('Y-m-d'),
                    'stock_days' => $stockDays,
                ];
                if ($canViewFinance) {
                    $item['cost_price'] = $cost !== null ? number_format($cost, 2, '.', '') : null;
                }
                $stagnantList[] = $item;
            }

            if ($canViewFinance && $cost !== null) {
                $topCostList[] = [
                    'id' => (int) $row->id,
                    'title' => $row->title,
                    'imei' => $row->imei,
                    'status' => $status,
                    'cost_price' => $cost,
                    'price_peer' => number_format($peer, 2, '.', ''),
                    'stock_days' => $stockDays,
                ];
            }
        }

        usort($stagnantList, fn (array $a, array $b) => $b['stock_days'] <=> $a['stock_days']);
        $stagnantOver30Count = count($stagnantList);
        $stagnantList = array_slice($stagnantList, 0, 20);

        $trends14d = DailyStoreStat::query()
            ->where('store_id', $storeId)
            ->where('stat_date', '>=', now()->subDays(13)->toDateString())
            ->orderBy('stat_date')
            ->get()
            ->map(function (DailyStoreStat $stat) use ($canViewFinance): array {
                $arr = $stat->toArray();
                if (! $canViewFinance) {
                    $arr['sold_amount'] = null;
                }
                return $arr;
            })
            ->all();

        $statusLabels = [
            0 => '草稿',
            1 => '待审核',
            2 => '在售',
            3 => '驳回',
            4 => '已售',
            5 => '已下架',
        ];
        $statusDistribution = [];
        foreach ($statusCounts as $st => $cnt) {
            $statusDistribution[] = ['status' => $st, 'label' => $statusLabels[$st], 'count' => $cnt];
        }

        $finance = null;
        if ($canViewFinance) {
            $soldProfitTotal = $soldRevenuePairedTotal - $soldCostPairedTotal;
            $soldProfitMonth = $soldRevenuePairedMonth - $soldCostPairedMonth;
            $onSaleExpectedProfit = $onSalePeerWithCost - $onSaleCostTotal;

            usort($topCostList, fn (array $a, array $b) => $b['cost_price'] <=> $a['cost_price']);
            $topCostFormatted = array_map(
                fn (array $it) => [
                    ...$it,
                    'cost_price' => number_format((float) $it['cost_price'], 2, '.', ''),
                ],
                array_slice($topCostList, 0, 5)
            );

            $categoryFinance = array_values($categoryMap);
            usort($categoryFinance, fn (array $a, array $b) => $b['cost_total'] <=> $a['cost_total']);
            $categoryFinance = array_map(
                fn (array $c) => [
                    'category_id' => $c['category_id'],
                    'name' => $c['name'],
                    'count' => $c['count'],
                    'cost_total' => number_format($c['cost_total'], 2, '.', ''),
                    'peer_total' => number_format($c['peer_total'], 2, '.', ''),
                ],
                $categoryFinance
            );

            $agingList = array_map(
                fn (array $b) => [
                    'key' => $b['key'],
                    'label' => $b['label'],
                    'count' => $b['count'],
                    'cost_total' => number_format($b['cost_total'], 2, '.', ''),
                    'peer_total' => number_format($b['peer_total'], 2, '.', ''),
                ],
                array_values($agingBuckets)
            );

            $trends30d = array_map(
                fn (array $d) => [
                    'date' => $d['date'],
                    'stocked_count' => $d['stocked_count'],
                    'stocked_cost' => round($d['stocked_cost'], 2),
                    'sold_count' => $d['sold_count'],
                    'sold_revenue' => round($d['sold_revenue'], 2),
                    'sold_profit' => round($d['sold_profit'], 2),
                ],
                array_values($dailyFinance)
            );

            $finance = [
                'inventory_cost_total' => number_format($inventoryCostTotal, 2, '.', ''),
                'inventory_cost_missing_count' => $inventoryCostMissing,
                'on_sale_cost_total' => number_format($onSaleCostTotal, 2, '.', ''),
                'on_sale_expected_profit' => number_format($onSaleExpectedProfit, 2, '.', ''),
                'on_sale_expected_margin' => $onSalePeerWithCost > 0
                    ? round(($onSaleExpectedProfit / $onSalePeerWithCost) * 100, 1)
                    : null,
                'stocked_count_month' => $stockedCountMonth,
                'stocked_cost_month' => number_format($stockedCostMonth, 2, '.', ''),
                'sold_revenue_total' => number_format($soldRevenueTotal, 2, '.', ''),
                'sold_revenue_month' => number_format($soldRevenueMonth, 2, '.', ''),
                'sold_revenue_today' => number_format($soldRevenueToday, 2, '.', ''),
                'sold_cost_paired_total' => number_format($soldCostPairedTotal, 2, '.', ''),
                'sold_cost_paired_month' => number_format($soldCostPairedMonth, 2, '.', ''),
                'sold_profit_total' => number_format($soldProfitTotal, 2, '.', ''),
                'sold_profit_month' => number_format($soldProfitMonth, 2, '.', ''),
                'sold_profit_today' => number_format($soldProfitToday, 2, '.', ''),
                'sold_profit_margin_total' => $soldRevenuePairedTotal > 0
                    ? round(($soldProfitTotal / $soldRevenuePairedTotal) * 100, 1)
                    : null,
                'sold_profit_margin_month' => $soldRevenuePairedMonth > 0
                    ? round(($soldProfitMonth / $soldRevenuePairedMonth) * 100, 1)
                    : null,
                'sold_paired_count_total' => $soldPairedCountTotal,
                'sold_paired_count_month' => $soldPairedCountMonth,
                'sold_missing_price_count' => $soldMissingPrice,
                'sold_missing_cost_count' => $soldMissingCost,
                'sold_missing_price_month' => $soldMissingPriceMonth,
                'sold_missing_cost_month' => $soldMissingCostMonth,
                'avg_turnover_days' => $turnoverCount > 0 ? round($turnoverDaysSum / $turnoverCount, 1) : 0,
                'aging_buckets' => $agingList,
                'category_finance' => $categoryFinance,
                'top_cost_products' => $topCostFormatted,
                'trends_30d' => $trends30d,
            ];
        }

        return $this->ok([
            'can_view_finance' => $canViewFinance,
            'in_stock_count' => $inStockCount,
            'on_sale_count' => $statusCounts[2],
            'on_sale_amount' => number_format($onSaleAmount, 2, '.', ''),
            'draft_count' => $statusCounts[0],
            'pending_audit_count' => $statusCounts[1],
            'rejected_count' => $statusCounts[3],
            'off_shelf_count' => $statusCounts[5],
            'sold_count_total' => $statusCounts[4],
            'sold_count_month' => $soldCountMonth,
            'sold_count_today' => $soldCountToday,
            'avg_stock_days' => $inStockCount > 0 ? round($inStockDaysSum / $inStockCount, 1) : 0,
            'stagnant_over_30d' => $stagnantOver30Count,
            'stagnant_products' => $stagnantList,
            'status_distribution' => $statusDistribution,
            'trends_14d' => $trends14d,
            'finance' => $finance,
        ]);
    }

    private function operatorHasPermission(Admin $operator, string $permission): bool
    {
        if ($operator->primaryRole?->permissions()->where('name', $permission)->exists()) {
            return true;
        }

        return $operator->can($permission);
    }
}
