<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permDefs = [
            ['group' => '门店端', 'name' => 'stats:store', 'display' => '查看本店数据统计', 'sort' => 11],
            ['group' => '门店端', 'name' => 'product:cost', 'display' => '查看/录入商品成本价', 'sort' => 12],
            ['group' => '门店端', 'name' => 'stats:finance', 'display' => '查看门店资金与毛利看板', 'sort' => 13],
            ['group' => '门店端', 'name' => 'announcement:manage', 'display' => '发布/管理本店公告', 'sort' => 14],
        ];
        foreach ($permDefs as $def) {
            Permission::query()->firstOrCreate(
                ['name' => $def['name'], 'guard_name' => 'sanctum'],
                ['group_name' => $def['group'], 'display_name' => $def['display'], 'sort' => $def['sort']]
            );
        }

        // 1. 门店店长：拥有门店端全部权限
        $owner = Role::query()->where('name', 'store_owner')->where('guard_name', 'sanctum')->first();
        if ($owner) {
            $owner->givePermissionTo([
                'product:create', 'product:submit', 'product:price', 'product:sold',
                'product:cost', 'store:staff', 'stats:store', 'stats:finance', 'announcement:manage',
            ]);
        }

        // 2. 门店录货员：允许录入/修改、送审、标记已售、录成本、看基础库存统计（不开放毛利/资金总览）
        $clerk = Role::query()->where('name', 'store_clerk')->where('guard_name', 'sanctum')->first();
        if ($clerk) {
            $clerk->update([
                'description' => '扫码录入/修改商品、录入成本价、提交审核、标记已售与查看基础库存统计',
            ]);
            $clerk->givePermissionTo(['product:create', 'product:submit', 'product:sold', 'product:cost', 'stats:store']);
        }

        // 3. 门店主管/副店长模板（不含员工管理与利润看板，总后台可按需微调）
        $manager = Role::query()->firstOrCreate(
            ['name' => 'store_manager', 'guard_name' => 'sanctum'],
            [
                'display_name' => '门店主管',
                'scope' => 'store',
                'description' => '负责商品录入/改价/下架/已售、成本录入、公告与基础统计（默认不含利润看板与员工管理）',
            ]
        );
        $manager->syncPermissions([
            'product:create', 'product:submit', 'product:price', 'product:sold',
            'product:cost', 'stats:store', 'announcement:manage',
        ]);

        // 4. 门店销售员模板（仅标记已售与查看基础库存/滞销提醒，不看成本与利润）
        $sales = Role::query()->firstOrCreate(
            ['name' => 'store_sales', 'guard_name' => 'sanctum'],
            [
                'display_name' => '门店销售员',
                'scope' => 'store',
                'description' => '查看基础库存与滞销提醒、标记商品已售（不可见成本与利润）',
            ]
        );
        $sales->syncPermissions(['product:sold', 'stats:store']);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Role::query()
            ->where('guard_name', 'sanctum')
            ->whereIn('name', ['store_manager', 'store_sales'])
            ->delete();

        $clerk = Role::query()->where('name', 'store_clerk')->where('guard_name', 'sanctum')->first();
        if ($clerk) {
            $clerk->revokePermissionTo(['product:sold', 'product:cost', 'stats:store']);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
