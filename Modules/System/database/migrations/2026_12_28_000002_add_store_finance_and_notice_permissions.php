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

        $defs = [
            ['group' => '门店端', 'name' => 'product:cost', 'display' => '查看/录入商品成本价', 'sort' => 12],
            ['group' => '门店端', 'name' => 'stats:finance', 'display' => '查看门店资金与毛利看板', 'sort' => 13],
            ['group' => '门店端', 'name' => 'announcement:manage', 'display' => '发布/管理本店公告', 'sort' => 14],
        ];

        foreach ($defs as $def) {
            Permission::query()->firstOrCreate(
                ['name' => $def['name'], 'guard_name' => 'sanctum'],
                [
                    'group_name' => $def['group'],
                    'display_name' => $def['display'],
                    'sort' => $def['sort'],
                ]
            );
        }

        // 默认授予店长角色（录货员默认不授予，可在总后台角色权限矩阵按需分配）
        $ownerRole = Role::query()
            ->where('name', 'store_owner')
            ->where('guard_name', 'sanctum')
            ->first();

        if ($ownerRole) {
            $ownerRole->givePermissionTo(['product:cost', 'stats:finance', 'announcement:manage']);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $names = ['product:cost', 'stats:finance', 'announcement:manage'];
        Permission::query()
            ->where('guard_name', 'sanctum')
            ->whereIn('name', $names)
            ->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
