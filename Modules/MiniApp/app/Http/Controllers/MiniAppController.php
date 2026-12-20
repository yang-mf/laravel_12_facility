<?php

declare(strict_types=1);

namespace Modules\MiniApp\Http\Controllers;

use App\Support\ApiResponse;
use App\Support\Enums\LeadEventType;
use App\Support\Enums\ProductStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\ConditionGrade;
use Modules\Catalog\Models\HomeQuickEntry;
use Modules\Product\Models\Product;
use Modules\Statistics\Models\DailyStoreStat;
use Modules\Store\Models\Store;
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
                'add_cart_prompt_text' => SystemConfig::getValue('add_cart_prompt_text'),
            ]);
        }

        $allCats = Category::query()->where('status', 1)->orderBy('sort')->orderBy('id')->get()->toArray();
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

        return $this->ok([
            'store' => $store->toPublicArray(),
            'is_renovating' => false,
            'quick_entries' => HomeQuickEntry::query()->where('status', 1)->orderBy('sort')->get(),
            'categories_l1' => Category::query()->where('level', 1)->where('status', 1)->orderBy('sort')->get(),
            'categories_tree' => $buildTree($allCats),
            'condition_grades' => ConditionGrade::query()->where('status', 1)->orderBy('sort')->get(),
            'add_cart_prompt_text' => SystemConfig::getValue('add_cart_prompt_text'),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $storeId = (int) $request->query('store_id', 0);
        if ($storeId > 0) {
            $store = Store::query()->find($storeId);
            if (! $store || (int) $store->status !== 1 || $store->isExpired()) {
                return $this->ok([], '门店正在装修中，请稍后再试', [
                    'is_renovating' => true,
                    'page' => 1,
                    'per_page' => 20,
                    'total' => 0,
                ]);
            }
        }

        // 硬性约束：小程序仅展示已审核上架的在售商品
        $query = Product::query()
            ->withoutGlobalScopes()
            ->with(['conditionGrade'])
            ->where('status', ProductStatus::OnSale->value);

        if ($storeId > 0) {
            $query->where('store_id', $storeId);
        }
        if ($request->filled('category_l1_id')) {
            $query->where('category_l1_id', (int) $request->query('category_l1_id'));
        }
        if ($request->filled('category_l2_id')) {
            $query->where('category_l2_id', (int) $request->query('category_l2_id'));
        }
        if ($request->filled('category_l3_id')) {
            $query->where('category_l3_id', (int) $request->query('category_l3_id'));
        }
        if ($request->filled('device_type')) {
            $query->where('device_type', (int) $request->query('device_type'));
        }
        if ($request->filled('condition_grade_ids')) {
            $ids = array_filter(array_map('intval', explode(',', (string) $request->query('condition_grade_ids'))));
            if ($ids !== []) {
                $query->whereIn('condition_grade_id', $ids);
            }
        }
        if ($request->filled('min_price')) {
            $query->where('price_peer', '>=', (float) $request->query('min_price'));
        }
        if ($request->filled('max_price')) {
            $query->where('price_peer', '<=', (float) $request->query('max_price'));
        }
        if ($request->filled('keyword')) {
            $kw = trim((string) $request->query('keyword'));
            $query->where(fn ($q) => $q->where('title', 'like', "%{$kw}%")->orWhere('imei', 'like', "%{$kw}%")->orWhere('imei_last4', 'like', "%{$kw}%"));
        }

        // 动态属性 AND 组合筛选
        if ($request->filled('attr_filters')) {
            $filters = json_decode((string) $request->query('attr_filters'), true);
            if (is_array($filters)) {
                foreach ($filters as $attrId => $optionId) {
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

        $paginator = $query->paginate((int) $request->query('per_page', 18));
        $items = collect($paginator->items())->map(function (Product $p): array {
            $arr = $p->toArray();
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
            return $this->fail('该商品已下架或正在审核中', 404);
        }

        $product->increment('view_count');

        $payload = $product->toArray();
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
            Product::query()->withoutGlobalScopes()->whereKey((int) $data['product_id'])->increment('contact_click_count');
        }

        return $this->ok(null, 'recorded');
    }
}
