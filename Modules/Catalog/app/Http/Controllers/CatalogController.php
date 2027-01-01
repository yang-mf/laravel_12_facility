<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryAttribute;
use Modules\Catalog\Models\CategoryAttributeOption;
use Modules\Catalog\Models\ConditionGrade;
use Modules\Catalog\Models\HomeQuickEntry;

class CatalogController extends Controller
{
    use ApiResponse;

    public const TREE_CACHE_KEY = Category::TREE_CACHE_KEY;

    // ==================== 公共只读接口（门店 & 小程序共用） ====================

    public function tree(): JsonResponse
    {
        $data = Cache::remember(self::TREE_CACHE_KEY, 3600, function (): array {
            $categories = Category::query()->where('status', 1)->orderBy('sort')->orderBy('id')->get();
            return $this->buildTree($categories->toArray());
        });

        return $this->ok($data);
    }

    public function flatCategories(Request $request): JsonResponse
    {
        $query = Category::query()->withCount('children');

        $hasParentFilter = $request->has('parent_id') && $request->query('parent_id') !== '' && is_numeric($request->query('parent_id'));
        $hasLevelFilter = $request->has('level') && $request->query('level') !== '' && is_numeric($request->query('level'));
        $keyword = trim((string) $request->query('keyword', ''));
        $hasKeyword = $keyword !== '' && $keyword !== 'undefined' && $keyword !== 'null';

        if ($hasParentFilter) {
            $query->where('parent_id', (int) $request->query('parent_id'));
        }
        if ($hasLevelFilter) {
            $query->where('level', (int) $request->query('level'));
        }
        if ($hasKeyword) {
            $query->where('name', 'like', "%{$keyword}%");
        }

        if ($hasParentFilter || $hasLevelFilter) {
            $query->orderBy('sort')->orderBy('id');
        } else {
            $query->orderBy('level')->orderBy('sort')->orderBy('id');
        }

        $withPath = filter_var($request->query('with_path', false), FILTER_VALIDATE_BOOLEAN);
        $attachParentPath = static function (array $items) use ($withPath): array {
            if (! $withPath || $items === []) {
                return $items;
            }
            $ancestorIds = [];
            foreach ($items as $item) {
                $parts = array_filter(explode('/', trim((string) ($item['path'] ?? ''), '/')));
                foreach ($parts as $pid) {
                    $num = (int) $pid;
                    if ($num > 0 && $num !== (int) $item['id']) {
                        $ancestorIds[$num] = true;
                    }
                }
            }
            $nameMap = $ancestorIds === []
                ? []
                : Category::query()->whereIn('id', array_keys($ancestorIds))->pluck('name', 'id')->all();

            foreach ($items as &$item) {
                $parts = array_filter(explode('/', trim((string) ($item['path'] ?? ''), '/')));
                $names = [];
                foreach ($parts as $pid) {
                    $num = (int) $pid;
                    if ($num > 0 && $num !== (int) $item['id'] && isset($nameMap[$num])) {
                        $names[] = $nameMap[$num];
                    }
                }
                $item['parent_path'] = implode(' / ', $names);
            }
            unset($item);

            return $items;
        };

        if ($request->filled('page') || $request->filled('per_page')) {
            $perPage = min(max((int) $request->query('per_page', 30), 1), 200);
            $paginator = $query->paginate($perPage);
            $items = $attachParentPath(collect($paginator->items())->map(fn (Category $c) => $c->toArray())->all());

            return $this->paginated($paginator, $items);
        }

        $items = $attachParentPath($query->get()->toArray());

        return $this->ok($items);
    }

    public function attributes(Request $request): JsonResponse
    {
        $isAdminRoute = $request->is('api/admin/*');

        $query = CategoryAttribute::query()
            ->with(['options' => function ($q) use ($isAdminRoute) {
                if (! $isAdminRoute) {
                    $q->where('status', 1);
                }
                $q->orderBy('sort')->orderBy('id');
            }])
            ->orderBy('sort')
            ->orderBy('id');

        if (! $isAdminRoute) {
            $query->where('status', 1);
        }

        if ($request->filled('category_l1_id')) {
            $query->where('category_id', (int) $request->query('category_l1_id'));
        }

        return $this->ok($query->get());
    }

    public function conditionGrades(): JsonResponse
    {
        return $this->ok(ConditionGrade::query()->where('status', 1)->orderBy('sort')->orderBy('id')->get());
    }

    public function allConditionGrades(): JsonResponse
    {
        return $this->ok(ConditionGrade::query()->orderBy('sort')->orderBy('id')->get());
    }

    public function quickEntries(): JsonResponse
    {
        return $this->ok(HomeQuickEntry::query()->where('status', 1)->orderBy('sort')->orderBy('id')->get());
    }

    public function allQuickEntries(): JsonResponse
    {
        return $this->ok(HomeQuickEntry::query()->orderBy('sort')->orderBy('id')->get());
    }

    // ==================== 总后台专属写接口（门店端严禁访问） ====================

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'parent_id' => ['required', 'integer', 'min:0'],
            'name' => ['required', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'integer', 'min:0'],
        ], [
            'name.required' => '请先填写分类名称',
            'name.max' => '分类名称太长了，请控制在 100 字以内',
        ]);

        $parentId = (int) $data['parent_id'];
        if ($parentId === 0) {
            $level = 1;
            $parentPath = '0/';
        } else {
            $parent = Category::query()->findOrFail($parentId);
            if ($parent->level >= 3) {
                return $this->fail('分类最多支持三级（品类 → 品牌 → 型号），不能再往下新建子分类', 422);
            }
            $level = $parent->level + 1;
            $parentPath = $parent->path;
        }

        $category = Category::query()->create([
            'parent_id' => $parentId,
            'level' => $level,
            'name' => trim($data['name']),
            'icon' => $data['icon'] ?? '',
            'path' => $parentPath,
            'sort' => (int) ($data['sort'] ?? 0),
            'status' => 1,
        ]);
        $category->update(['path' => $parentPath.$category->id.'/']);

        Category::forgetTreeCache();

        return $this->ok($category->fresh(), '分类创建成功');
    }

    public function updateCategory(Request $request, Category $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:255'],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'in:0,1'],
        ]);

        if (array_key_exists('icon', $data) && $data['icon'] === null) {
            $data['icon'] = '';
        }

        $category->update($data);
        Category::forgetTreeCache();

        return $this->ok($category->fresh(), '分类已更新');
    }

    public function destroyCategory(Category $category): JsonResponse
    {
        $hasChildren = Category::query()->where('parent_id', $category->id)->exists();
        if ($hasChildren) {
            return $this->fail('这个分类下面还有子分类，请先删掉里面的子分类再删除它', 422);
        }

        $category->delete();
        Category::forgetTreeCache();

        return $this->ok(null, '分类已删除');
    }

    public function storeAttribute(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:50'],
            'code' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/'],
            'input_type' => ['required', 'in:select,text,number'],
            'unit' => ['nullable', 'string', 'max:20'],
            'is_required' => ['nullable', 'boolean'],
            'is_filterable' => ['nullable', 'boolean'],
            'is_card_highlight' => ['nullable', 'boolean'],
            'is_detail_visible' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'options' => ['nullable', 'array'],
            'options.*' => ['string', 'max:64'],
        ], [
            'category_id.required' => '请先选择要绑定的一级分类',
            'name.required' => '请填写属性名称（如内存、颜色）',
            'code.required' => '请填写属性英文标识（如 storage）',
            'code.regex' => '属性标识只能用小写字母、数字和下划线',
            'input_type.required' => '请选择属性填写方式（下拉选择 / 文字 / 数字）',
        ]);

        $cat = Category::query()->findOrFail($data['category_id']);
        if ($cat->level !== 1) {
            return $this->fail('属性只能加在一级分类（如手机、平板）下面，请先切到一级分类再添加', 422);
        }

        $attr = CategoryAttribute::query()->create([
            'category_id' => $cat->id,
            'name' => trim($data['name']),
            'code' => trim($data['code']),
            'input_type' => $data['input_type'],
            'unit' => $data['unit'] ?? '',
            'is_required' => (bool) ($data['is_required'] ?? false),
            'is_filterable' => (bool) ($data['is_filterable'] ?? false),
            'is_card_highlight' => (bool) ($data['is_card_highlight'] ?? false),
            'is_detail_visible' => (bool) ($data['is_detail_visible'] ?? true),
            'sort' => (int) ($data['sort'] ?? 0),
            'status' => 1,
        ]);

        if ($attr->input_type === 'select' && ! empty($data['options'])) {
            foreach (array_values($data['options']) as $idx => $label) {
                $label = trim((string) $label);
                if ($label === '') {
                    continue;
                }
                CategoryAttributeOption::query()->create([
                    'attribute_id' => $attr->id,
                    'label' => $label,
                    'sort' => $idx + 1,
                    'status' => 1,
                ]);
            }
        }

        return $this->ok($attr->fresh('options'), '属性模板创建成功');
    }

    public function destroyAttribute(CategoryAttribute $attribute): JsonResponse
    {
        $name = $attribute->name;
        $attribute->options()->delete();
        $attribute->delete();

        return $this->ok(null, "已删除属性「{$name}」");
    }

    public function addOption(Request $request, CategoryAttribute $attribute): JsonResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:64'],
        ], [
            'label.required' => '请先填写选项名称再添加',
        ]);

        $label = trim($data['label']);
        $exists = $attribute->options()->where('label', $label)->exists();
        if ($exists) {
            return $this->fail("选项「{$label}」已存在", 422);
        }

        $sort = (int) $attribute->options()->max('sort') + 1;
        $option = $attribute->options()->create([
            'label' => $label,
            'sort' => $sort,
            'status' => 1,
        ]);

        return $this->ok($option, "已添加选项「{$label}」");
    }

    public function deleteOption(CategoryAttribute $attribute, CategoryAttributeOption $option): JsonResponse
    {
        if ($option->attribute_id !== $attribute->id) {
            return $this->fail('这个选项不属于当前属性，请刷新页面后重新操作', 422);
        }

        $label = $option->label;
        $option->delete();

        return $this->ok(null, "已删除选项「{$label}」");
    }

    public function storeConditionGrade(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:32'],
            'badge_color' => ['nullable', 'string', 'max:16'],
            'sort' => ['nullable', 'integer', 'min:0'],
        ], [
            'name.required' => '请填写成色名称（如 99新）',
        ]);

        $item = ConditionGrade::query()->create([
            'name' => trim($data['name']),
            'badge_color' => $data['badge_color'] ?? '#EA580C',
            'sort' => (int) ($data['sort'] ?? (ConditionGrade::query()->max('sort') + 1)),
            'status' => 1,
        ]);

        return $this->ok($item, '成色标签已新增');
    }

    public function updateConditionGrade(Request $request, ConditionGrade $grade): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:32'],
            'badge_color' => ['sometimes', 'string', 'max:16'],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'in:0,1'],
        ]);

        $grade->update($data);

        return $this->ok($grade->fresh(), '成色标签已更新');
    }

    public function destroyConditionGrade(ConditionGrade $grade): JsonResponse
    {
        $grade->delete();

        return $this->ok(null, '成色标签已删除');
    }

    public function storeQuickEntry(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:32'],
            'image' => ['nullable', 'string', 'max:255'],
            'accent_bg' => ['nullable', 'string', 'max:16'],
            'filter_payload' => ['required', 'array'],
            'sort' => ['nullable', 'integer', 'min:0'],
        ], [
            'title.required' => '请填写入口标题',
            'filter_payload.required' => '请先设置点击后要筛选的条件',
        ]);

        $entry = HomeQuickEntry::query()->create([
            'title' => trim($data['title']),
            'image' => $data['image'] ?? '',
            'accent_bg' => $data['accent_bg'] ?? '#F8FAFC',
            'filter_payload' => $data['filter_payload'],
            'sort' => (int) ($data['sort'] ?? (HomeQuickEntry::query()->max('sort') + 1)),
            'status' => 1,
        ]);

        return $this->ok($entry, '金刚区入口已新增');
    }

    public function updateQuickEntry(Request $request, HomeQuickEntry $entry): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:32'],
            'image' => ['nullable', 'string', 'max:255'],
            'accent_bg' => ['sometimes', 'string', 'max:16'],
            'filter_payload' => ['sometimes', 'array'],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'in:0,1'],
        ]);

        if (array_key_exists('image', $data) && $data['image'] === null) {
            $data['image'] = '';
        }

        $entry->update($data);

        return $this->ok($entry->fresh(), '金刚区入口已更新');
    }

    public function destroyQuickEntry(HomeQuickEntry $entry): JsonResponse
    {
        $entry->delete();

        return $this->ok(null, '金刚区入口已删除');
    }

    private function buildTree(array $items, int $parentId = 0): array
    {
        $branch = [];
        foreach ($items as $item) {
            if ((int) $item['parent_id'] === $parentId) {
                $children = $this->buildTree($items, (int) $item['id']);
                $item['children'] = $children;
                $branch[] = $item;
            }
        }
        return $branch;
    }
}
