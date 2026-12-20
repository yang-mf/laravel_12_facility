<?php

declare(strict_types=1);

namespace Modules\Statistics\Http\Controllers;

use App\Support\ApiResponse;
use App\Support\Enums\ProductStatus;
use App\Support\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Models\Category;
use Modules\Product\Models\Product;
use Modules\Statistics\Models\DailyStoreStat;
use Modules\Store\Models\Store;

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

    public function storeOverview(): JsonResponse
    {
        $storeId = StoreContext::id();
        $onSaleQuery = Product::query()->where('store_id', $storeId)->where('status', ProductStatus::OnSale->value);

        $stagnantList = (clone $onSaleQuery)
            ->where('published_at', '<=', now()->subDays(30))
            ->orderBy('published_at')
            ->limit(20)
            ->get(['id', 'title', 'imei', 'price_peer', 'published_at']);

        return $this->ok([
            'on_sale_count' => (clone $onSaleQuery)->count(),
            'on_sale_amount' => number_format((float) (clone $onSaleQuery)->sum('price_peer'), 2, '.', ''),
            'pending_audit_count' => Product::query()->where('store_id', $storeId)->where('status', ProductStatus::PendingAudit->value)->count(),
            'rejected_count' => Product::query()->where('store_id', $storeId)->where('status', ProductStatus::Rejected->value)->count(),
            'sold_count_total' => Product::query()->where('store_id', $storeId)->where('status', ProductStatus::Sold->value)->count(),
            'stagnant_over_30d' => (clone $onSaleQuery)->where('published_at', '<=', now()->subDays(30))->count(),
            'stagnant_products' => $stagnantList,
            'trends_14d' => DailyStoreStat::query()
                ->where('store_id', $storeId)
                ->where('stat_date', '>=', now()->subDays(13)->toDateString())
                ->orderBy('stat_date')
                ->get(),
        ]);
    }
}
