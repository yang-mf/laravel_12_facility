<?php

declare(strict_types=1);

namespace Modules\MiniApp\Http\Controllers;

use App\Support\ApiResponse;
use App\Support\Enums\LeadEventType;
use App\Support\Enums\ProductStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\ConditionGrade;
use Modules\Catalog\Models\HomeQuickEntry;
use Modules\Product\Models\Product;
use Modules\Statistics\Models\DailyStoreStat;
use Modules\Store\Models\Store;
use Modules\System\Models\Announcement;
use Modules\System\Models\SystemConfig;

class MiniAppController extends Controller
{
    use ApiResponse;

    public function stores(): JsonResponse
    {
        $stores = Store::query()
            ->where('status', 1)
            ->orderBy('id')
            ->get()
            ->map(fn (Store $s) => $s->toPublicArray());

        return $this->ok($stores);
    }

    public function home(int $storeId): JsonResponse
    {
        $store = Store::query()->where('status', 1)->findOrFail($storeId);

        if ($store->isExpired()) {
            return $this->ok([
                'store' => $store->toPublicArray(),
                'is_renovating' => true,
                'message' => '门店正在装修中，请稍后再试',
                'quick_entries' => [],
                'categories_l1' => [],
                'categories_tree' => [],
                'condition_grades' => [],
                'latest_announcement' => null,
                'add_cart_prompt_text' => SystemConfig::getValue('add_cart_prompt_text'),
            ]);
        }

        $categoriesTree = Cache::remember(
            Category::storeTreeCacheKey($storeId),
            600,
            function () use ($storeId): array {
                $activeRows = DB::table('products')
                    ->where('store_id', $storeId)
                    ->where('status', ProductStatus::OnSale->value)
                    ->whereNull('deleted_at')
                    ->select('category_l1_id', 'category_l2_id', 'category_l3_id')
                    ->groupBy('category_l1_id', 'category_l2_id', 'category_l3_id')
                    ->get();

                if ($activeRows->isEmpty()) {
                    return [];
                }

                $allowedIds = [];
                foreach ($activeRows as $row) {
                    if ($row->category_l1_id) {
                        $allowedIds[(int) $row->category_l1_id] = true;
                    }
                    if ($row->category_l2_id) {
                        $allowedIds[(int) $row->category_l2_id] = true;
                    }
                    if ($row->category_l3_id) {
                        $allowedIds[(int) $row->category_l3_id] = true;
                    }
                }

                $allCats = Category::query()
                    ->where('status', 1)
                    ->whereIn('id', array_keys($allowedIds))
                    ->orderBy('sort')
                    ->orderBy('id')
                    ->get()
                    ->toArray();

                $buildTree = function (array $items, int $parentId = 0) use (&$buildTree): array {
                    $branch = [];
                    foreach ($items as $item) {
                        if ((int) $item['parent_id'] === $parentId) {
                            $item['children'] = $buildTree($items, (int) $item['id']);
                            $branch[] = $item;
                        }
                    }
                    return $branch;
                };

                return $buildTree($allCats);
            }
        );

        $categoriesL1 = array_values(array_map(
            static function (array $cat): array {
                $copy = $cat;
                unset($copy['children']);
                return $copy;
            },
            $categoriesTree
        ));

        $latestNotice = Announcement::query()
            ->with('store:id,name')
            ->active()
            ->visibleToStore($storeId)
            ->orderByDesc('is_pinned')
            ->orderByDesc('id')
            ->first();

        return $this->ok([
            'store' => $store->toPublicArray(),
            'is_renovating' => false,
            'quick_entries' => HomeQuickEntry::query()->where('status', 1)->orderBy('sort')->orderBy('id')->get(),
            'categories_l1' => $categoriesL1,
            'categories_tree' => $categoriesTree,
            'condition_grades' => ConditionGrade::query()->where('status', 1)->orderBy('sort')->orderBy('id')->get(),
            'latest_announcement' => $latestNotice?->toPublicArray(),
            'add_cart_prompt_text' => SystemConfig::getValue('add_cart_prompt_text'),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $rawStoreId = $request->query('store_id');
        $storeId = is_numeric($rawStoreId) ? (int) $rawStoreId : 0;
        if ($storeId <= 0) {
            return $this->ok([], '请通过门店专属分享链接或二维码进入', [
                'page' => 1,
                'per_page' => 20,
                'total' => 0,
                'last_page' => 1,
            ]);
        }

        $store = Store::query()->find($storeId);
        if (! $store || (int) $store->status !== 1 || $store->isExpired()) {
            return $this->ok([], '门店正在装修中，请稍后再试', [
                'is_renovating' => true,
                'page' => 1,
                'per_page' => 20,
                'total' => 0,
                'last_page' => 1,
            ]);
        }

        $clean = static function (mixed $val): ?string {
            if ($val === null) {
                return null;
            }
            $s = trim((string) $val);
            if ($s === '' || $s === 'undefined' || $s === 'null') {
                return null;
            }
            return $s;
        };

        // 硬性约束：小程序仅展示当前分享门店下已审核上架的在售商品
        $query = Product::query()
            ->withoutGlobalScopes()
            ->with(['conditionGrade'])
            ->where('status', ProductStatus::OnSale->value)
            ->where('store_id', $storeId);

        if (($v = $clean($request->query('category_l1_id'))) !== null && is_numeric($v)) {
            $query->where('category_l1_id', (int) $v);
        }
        if (($v = $clean($request->query('category_l2_id'))) !== null && is_numeric($v)) {
            $query->where('category_l2_id', (int) $v);
        }
        if (($v = $clean($request->query('category_l3_id'))) !== null && is_numeric($v)) {
            $query->where('category_l3_id', (int) $v);
        }
        if (($v = $clean($request->query('device_type'))) !== null && is_numeric($v)) {
            $query->where('device_type', (int) $v);
        }
        if (($v = $clean($request->query('condition_grade_ids'))) !== null) {
            $ids = array_filter(array_map('intval', explode(',', $v)));
            if ($ids !== []) {
                $query->whereIn('condition_grade_id', $ids);
            }
        }
        if (($v = $clean($request->query('min_price'))) !== null && is_numeric($v)) {
            $query->where('price_peer', '>=', (float) $v);
        }
        if (($v = $clean($request->query('max_price'))) !== null && is_numeric($v)) {
            $query->where('price_peer', '<=', (float) $v);
        }
        if (($kw = $clean($request->query('keyword'))) !== null) {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$kw}%")->orWhere('imei', 'like', "%{$kw}%")->orWhere('imei_last4', 'like', "%{$kw}%"));
        }

        // 动态属性 AND 组合筛选
        if (($rawFilters = $clean($request->query('attr_filters'))) !== null) {
            $filters = json_decode($rawFilters, true);
            if (is_array($filters)) {
                foreach ($filters as $attrId => $optionId) {
                    if (! is_numeric($attrId) || ! is_numeric($optionId)) {
                        continue;
                    }
                    $query->whereHas('attributeValues', fn ($q) => $q
                        ->where('attribute_id', (int) $attrId)
                        ->where('option_id', (int) $optionId));
                }
            }
        }

        match ($request->query('sort', 'latest')) {
            'price_asc' => $query->orderBy('price_peer'),
            'price_desc' => $query->orderByDesc('price_peer'),
            default => $query->orderByDesc('published_at'),
        };

        $paginator = $query->paginate(min(max((int) $request->query('per_page', 18), 1), 100));
        $items = collect($paginator->items())->map(function (Product $p): array {
            $arr = $p->toArray();
            unset($arr['cost_price'], $arr['sold_price'], $arr['stocked_at'], $arr['active_imei_key']);
            $arr['imei'] = $p->maskedImei();
            $arr['imei_masked'] = $p->maskedImei();
            return $arr;
        })->all();

        return $this->paginated($paginator, $items);
    }

    public function productDetail(int $id): JsonResponse
    {
        $product = Product::query()->withoutGlobalScopes()->with('conditionGrade')->findOrFail($id);
        $store = Store::query()->find($product->store_id);

        if (! $store || (int) $store->status !== 1 || $store->isExpired()) {
            return $this->ok([
                'is_renovating' => true,
                'message' => '门店正在装修中，请稍后再试',
            ]);
        }

        if ($product->status !== ProductStatus::OnSale) {
            return $this->fail('这件商品已下架或正在审核，暂时不能查看，请返回门店逛逛其他现货', 404);
        }

        $product->increment('view_count');

        $payload = $product->toArray();
        unset($payload['cost_price'], $payload['sold_price'], $payload['stocked_at'], $payload['active_imei_key']);
        $payload['imei'] = $product->maskedImei();
        $payload['imei_masked'] = $product->maskedImei();
        $payload['store'] = $store->toPublicArray();
        $payload['add_cart_prompt_text'] = SystemConfig::getValue('add_cart_prompt_text');

        return $this->ok($payload);
    }

    public function trackEvent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'product_id' => ['nullable', 'integer'],
            'event_type' => ['required', Rule::enum(LeadEventType::class)],
        ]);

        DB::table('store_lead_events')->insert([
            'store_id' => (int) $data['store_id'],
            'product_id' => $data['product_id'] ?? null,
            'event_type' => $data['event_type'],
            'created_at' => now(),
        ]);

        $stat = DailyStoreStat::query()->firstOrCreate(
            ['stat_date' => now()->toDateString(), 'store_id' => (int) $data['store_id']]
        );

        match ($data['event_type']) {
            LeadEventType::ViewProduct->value => $stat->increment('view_count'),
            LeadEventType::CopyPhone->value, LeadEventType::MakeCall->value, LeadEventType::OpenContact->value => $stat->increment('call_or_copy_count'),
            LeadEventType::OpenNav->value => $stat->increment('nav_click_count'),
            LeadEventType::ClickAddCartPrompt->value => $stat->increment('cart_prompt_count'),
        };

        if (! empty($data['product_id']) && in_array($data['event_type'], ['open_contact', 'copy_phone', 'make_call', 'click_add_cart_prompt'], true)) {
            Product::query()
                ->withoutGlobalScopes()
                ->where('store_id', (int) $data['store_id'])
                ->whereKey((int) $data['product_id'])
                ->increment('contact_click_count');
        }

        return $this->ok(null, 'recorded');
    }
}
