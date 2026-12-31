<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryAttribute;
use Modules\Catalog\Models\CategoryAttributeOption;
use Modules\Catalog\Models\ConditionGrade;
use Modules\Catalog\Models\HomeQuickEntry;
use Modules\Store\Models\Store;
use Modules\System\Models\Admin;
use Modules\System\Models\SystemConfig;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $defaultPassword = (string) env('DEFAULT_ADMIN_PASSWORD', 'ChangeMe123!');

        // 1. 权限节点
        $permDefs = [
            ['group' => '总后台', 'name' => 'store:manage', 'display' => '创建/编辑/启停/延期门店'],
            ['group' => '总后台', 'name' => 'rbac:manage', 'display' => '角色与管理员账号配置'],
            ['group' => '总后台', 'name' => 'catalog:write', 'display' => '三级分类与属性模板维护'],
            ['group' => '总后台', 'name' => 'product:audit', 'display' => '商品审核与违规强下架'],
            ['group' => '总后台', 'name' => 'stats:platform', 'display' => '查看全平台数据大盘'],
            ['group' => '门店端', 'name' => 'product:create', 'display' => '双端扫码录入/草稿保存'],
            ['group' => '门店端', 'name' => 'product:submit', 'display' => '提交上架审核'],
            ['group' => '门店端', 'name' => 'product:price', 'display' => '快捷改价与下架'],
            ['group' => '门店端', 'name' => 'product:sold', 'display' => '手动标记已售'],
            ['group' => '门店端', 'name' => 'store:staff', 'display' => '店内员工与店铺资料'],
            ['group' => '门店端', 'name' => 'stats:store', 'display' => '查看本店数据统计'],
            ['group' => '门店端', 'name' => 'product:cost', 'display' => '查看/录入商品成本价'],
            ['group' => '门店端', 'name' => 'stats:finance', 'display' => '查看门店资金与毛利看板'],
            ['group' => '门店端', 'name' => 'announcement:manage', 'display' => '发布/管理本店公告'],
        ];

        foreach ($permDefs as $idx => $def) {
            Permission::query()->firstOrCreate(
                ['name' => $def['name'], 'guard_name' => 'sanctum'],
                ['group_name' => $def['group'], 'display_name' => $def['display'], 'sort' => $idx + 1]
            );
        }

        // 2. 角色模板
        $roleDefs = [
            [
                'name' => 'super_admin', 'display' => '超级管理员', 'scope' => 'platform',
                'desc' => '拥有总后台全部权限',
                'perms' => ['store:manage', 'rbac:manage', 'catalog:write', 'product:audit', 'stats:platform'],
            ],
            [
                'name' => 'auditor', 'display' => '平台审核员', 'scope' => 'platform',
                'desc' => '负责商品上架审核、驳回与违规强下架',
                'perms' => ['product:audit', 'stats:platform'],
            ],
            [
                'name' => 'store_owner', 'display' => '门店店长', 'scope' => 'store',
                'desc' => '门店全权操作（仅限本店数据，不可改分类与跳过审核）',
                'perms' => ['product:create', 'product:submit', 'product:price', 'product:sold', 'product:cost', 'store:staff', 'stats:store', 'stats:finance', 'announcement:manage'],
            ],
            [
                'name' => 'store_manager', 'display' => '门店主管', 'scope' => 'store',
                'desc' => '负责商品录入/改价/下架/已售、成本录入、公告与基础统计（默认不含利润看板与员工管理）',
                'perms' => ['product:create', 'product:submit', 'product:price', 'product:sold', 'product:cost', 'stats:store', 'announcement:manage'],
            ],
            [
                'name' => 'store_clerk', 'display' => '门店录货员', 'scope' => 'store',
                'desc' => '扫码录入/修改商品、录入成本价、提交审核、标记已售与查看基础库存统计',
                'perms' => ['product:create', 'product:submit', 'product:sold', 'product:cost', 'stats:store'],
            ],
            [
                'name' => 'store_sales', 'display' => '门店销售员', 'scope' => 'store',
                'desc' => '查看基础库存与滞销提醒、标记商品已售（不可见成本与利润）',
                'perms' => ['product:sold', 'stats:store'],
            ],
        ];

        $roles = [];
        foreach ($roleDefs as $def) {
            $role = Role::query()->firstOrCreate(
                ['name' => $def['name'], 'guard_name' => 'sanctum'],
                ['display_name' => $def['display'], 'scope' => $def['scope'], 'description' => $def['desc']]
            );
            $role->syncPermissions($def['perms']);
            $roles[$def['name']] = $role;
        }

        // 3. 系统默认配置
        SystemConfig::putMany(SystemConfig::defaults());

        // 4. 平台账号
        $superAdmin = Admin::query()->firstOrCreate(
            ['username' => 'admin'],
            [
                'store_id' => null,
                'password' => $defaultPassword,
                'real_name' => '总后台·林晨',
                'phone' => '13800000001',
                'is_store_owner' => false,
                'role_id' => $roles['super_admin']->id,
                'status' => 1,
            ]
        );
        $superAdmin->syncRoles(['super_admin']);

        $auditor = Admin::query()->firstOrCreate(
            ['username' => 'auditor01'],
            [
                'store_id' => null,
                'password' => $defaultPassword,
                'real_name' => '平台审核员·林晨',
                'phone' => '13800000002',
                'is_store_owner' => false,
                'role_id' => $roles['auditor']->id,
                'status' => 1,
            ]
        );
        $auditor->syncRoles(['auditor']);

        // 5. 示例门店与店长/员工账号
        $store1 = Store::query()->firstOrCreate(
            ['code' => 'CS001'],
            [
                'name' => '邨盛楼上',
                'contact_name' => '陈志强',
                'contact_phone' => '13823119806',
                'contact_wechat' => 'cunsheng_phone',
                'province' => '广东省',
                'city' => '深圳市',
                'district' => '福田区',
                'address' => '华强北街道振华路邨盛数码广场3楼308室',
                'latitude' => 22.5469500,
                'longitude' => 114.0859400,
                'business_hours' => '10:00-21:00',
                'watermark_enabled' => true,
                'watermark_text' => '邨盛楼上实拍',
                'skip_audit' => false,
                'expires_at' => now()->addDays(180),
                'status' => 1,
            ]
        );

        Admin::query()->firstOrCreate(
            ['username' => 'cunsheng_boss'],
            [
                'store_id' => $store1->id,
                'password' => $defaultPassword,
                'real_name' => '陈店长',
                'phone' => '13823119806',
                'is_store_owner' => true,
                'role_id' => $roles['store_owner']->id,
                'status' => 1,
            ]
        )->syncRoles(['store_owner']);

        Admin::query()->firstOrCreate(
            ['username' => 'cunsheng_ajie'],
            [
                'store_id' => $store1->id,
                'password' => $defaultPassword,
                'real_name' => '阿杰',
                'phone' => '13823119899',
                'is_store_owner' => false,
                'role_id' => $roles['store_clerk']->id,
                'status' => 1,
            ]
        )->syncRoles(['store_clerk']);

        // 6. 三级分类基础数据（手机 / 平板 / 手表 / 耳机）
        $l1Phone = Category::query()->firstOrCreate(['parent_id' => 0, 'name' => '手机'], ['level' => 1, 'path' => '0/1/', 'sort' => 1, 'status' => 1]);
        $l1Tablet = Category::query()->firstOrCreate(['parent_id' => 0, 'name' => '平板电脑'], ['level' => 1, 'path' => '0/2/', 'sort' => 2, 'status' => 1]);
        $l1Watch = Category::query()->firstOrCreate(['parent_id' => 0, 'name' => '智能手表'], ['level' => 1, 'path' => '0/3/', 'sort' => 3, 'status' => 1]);
        $l1Ear = Category::query()->firstOrCreate(['parent_id' => 0, 'name' => '耳机'], ['level' => 1, 'path' => '0/4/', 'sort' => 4, 'status' => 1]);

        foreach ([$l1Phone, $l1Tablet, $l1Watch, $l1Ear] as $c) {
            $c->update(['path' => "0/{$c->id}/"]);
        }

        $l2Apple = Category::query()->firstOrCreate(['parent_id' => $l1Phone->id, 'name' => '苹果'], ['level' => 2, 'path' => "0/{$l1Phone->id}/", 'sort' => 1, 'status' => 1]);
        $l2Apple->update(['path' => "0/{$l1Phone->id}/{$l2Apple->id}/"]);
        $l2Huawei = Category::query()->firstOrCreate(['parent_id' => $l1Phone->id, 'name' => '华为'], ['level' => 2, 'path' => "0/{$l1Phone->id}/", 'sort' => 2, 'status' => 1]);
        $l2Huawei->update(['path' => "0/{$l1Phone->id}/{$l2Huawei->id}/"]);

        foreach (['iPhone 17 Pro Max', 'iPhone 17 Pro', 'iPhone 16 Pro Max'] as $idx => $modelName) {
            $m = Category::query()->firstOrCreate(['parent_id' => $l2Apple->id, 'name' => $modelName], ['level' => 3, 'path' => $l2Apple->path, 'sort' => $idx + 1, 'status' => 1]);
            $m->update(['path' => $l2Apple->path.$m->id.'/']);
        }
        foreach (['Mate 70 Pro', 'Mate X6 折叠屏'] as $idx => $modelName) {
            $m = Category::query()->firstOrCreate(['parent_id' => $l2Huawei->id, 'name' => $modelName], ['level' => 3, 'path' => $l2Huawei->path, 'sort' => $idx + 1, 'status' => 1]);
            $m->update(['path' => $l2Huawei->path.$m->id.'/']);
        }

        // 7. 手机动态属性模板（严格按业务顺序排列）
        $phoneAttrs = [
            ['code' => 'battery_health', 'name' => '电池健康', 'input_type' => 'number', 'unit' => '%', 'is_required' => true, 'is_filterable' => false, 'is_card_highlight' => true, 'options' => []],
            ['code' => 'storage', 'name' => '内存', 'input_type' => 'select', 'unit' => '', 'is_required' => true, 'is_filterable' => true, 'is_card_highlight' => false, 'options' => ['64G', '128G', '256G', '512G', '1T', '2T']],
            ['code' => 'color_family', 'name' => '基础色系', 'input_type' => 'select', 'unit' => '', 'is_required' => true, 'is_filterable' => true, 'is_card_highlight' => false, 'options' => ['黑色', '白色', '银灰', '金', '蓝', '绿', '紫', '粉', '红', '橙', '棕', '钛金属或原色', '其他']],
            ['code' => 'color_name', 'name' => '官方颜色名', 'input_type' => 'text', 'unit' => '', 'is_required' => false, 'is_filterable' => false, 'is_card_highlight' => false, 'options' => []],
            ['code' => 'channel', 'name' => '购买渠道', 'input_type' => 'select', 'unit' => '', 'is_required' => true, 'is_filterable' => true, 'is_card_highlight' => false, 'options' => ['国行', '港版', '澳门版', '台版', '美版', '日版', '韩版', '欧版(国际版)', '其他']],
            ['code' => 'sub_model', 'name' => '小型号', 'input_type' => 'text', 'unit' => '', 'is_required' => false, 'is_filterable' => false, 'is_card_highlight' => false, 'options' => []],
            ['code' => 'os_version', 'name' => '系统版本', 'input_type' => 'text', 'unit' => '', 'is_required' => false, 'is_filterable' => false, 'is_card_highlight' => false, 'options' => []],
            ['code' => 'warranty', 'name' => '店保', 'input_type' => 'select', 'unit' => '', 'is_required' => true, 'is_filterable' => true, 'is_card_highlight' => false, 'options' => ['7天', '15天', '30天', '90天', '180天', '1年', '原厂在保', '过保']],
            ['code' => 'cycle_count', 'name' => '电池循环次数', 'input_type' => 'number', 'unit' => '次', 'is_required' => false, 'is_filterable' => false, 'is_card_highlight' => false, 'options' => []],
        ];

        foreach ($phoneAttrs as $idx => $def) {
            $attr = CategoryAttribute::query()->updateOrCreate(
                ['category_id' => $l1Phone->id, 'code' => $def['code']],
                [
                    'name' => $def['name'],
                    'input_type' => $def['input_type'],
                    'unit' => $def['unit'],
                    'is_required' => $def['is_required'],
                    'is_filterable' => $def['is_filterable'],
                    'is_card_highlight' => $def['is_card_highlight'],
                    'is_detail_visible' => true,
                    'sort' => $idx + 1,
                    'status' => 1,
                ]
            );
            foreach ($def['options'] as $oIdx => $label) {
                CategoryAttributeOption::query()->updateOrCreate(
                    ['attribute_id' => $attr->id, 'label' => $label],
                    ['sort' => $oIdx + 1, 'status' => 1]
                );
            }
        }

        // 8. 成色字典（12 项）
        $grades = [
            ['99新', '#F97316'], ['98新', '#EA580C'], ['充新', '#D97706'], ['97新', '#EA580C'],
            ['96新', '#EA580C'], ['95新', '#E11D48'], ['靓机', '#EA580C'], ['9成新', '#D97706'],
            ['小花靓', '#E11D48'], ['小花', '#F97316'], ['8成新', '#64748B'], ['7新以下', '#64748B'],
        ];
        foreach ($grades as $idx => [$name, $color]) {
            ConditionGrade::query()->firstOrCreate(['name' => $name], ['badge_color' => $color, 'sort' => $idx + 1, 'status' => 1]);
        }

        // 9. 首页金刚区（示例）
        $entries = [
            ['苹果专区', '#EEF2FF', ['category_l1_id' => $l1Phone->id, 'category_l2_id' => $l2Apple->id]],
            ['安卓专区', '#FFF7ED', ['category_l1_id' => $l1Phone->id, 'keyword' => '华为']],
            ['500元内', '#F0F9FF', ['max_price' => 500]],
            ['1千-2千元', '#FEF2F2', ['min_price' => 1000, 'max_price' => 2000]],
            ['3千-4千元', '#F5F3FF', ['min_price' => 3000, 'max_price' => 4000]],
            ['6千元以上', '#FFF7ED', ['min_price' => 6000]],
        ];
        foreach ($entries as $idx => [$title, $bg, $payload]) {
            HomeQuickEntry::query()->firstOrCreate(
                ['title' => $title],
                ['image' => '', 'accent_bg' => $bg, 'filter_payload' => $payload, 'sort' => $idx + 1, 'status' => 1]
            );
        }
    }
}
