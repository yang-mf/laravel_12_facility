<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 在执行 php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
 * 生成基础权限表后，运行此迁移扩展平台/门店域与菜单字段
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            if (! Schema::hasColumn('roles', 'scope')) {
                $table->string('scope', 16)->default('platform')->after('guard_name')->comment('platform|store');
            }
            if (! Schema::hasColumn('roles', 'store_id')) {
                $table->unsignedBigInteger('store_id')->nullable()->after('scope')->comment('NULL=平台模板角色');
            }
            if (! Schema::hasColumn('roles', 'display_name')) {
                $table->string('display_name', 64)->nullable()->after('name');
            }
            if (! Schema::hasColumn('roles', 'description')) {
                $table->string('description', 255)->nullable()->after('display_name');
            }
        });

        Schema::table('permissions', function (Blueprint $table) {
            if (! Schema::hasColumn('permissions', 'group_name')) {
                $table->string('group_name', 32)->nullable()->after('guard_name');
            }
            if (! Schema::hasColumn('permissions', 'display_name')) {
                $table->string('display_name', 64)->nullable()->after('name');
            }
            if (! Schema::hasColumn('permissions', 'sort')) {
                $table->unsignedInteger('sort')->default(0)->after('display_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['scope', 'store_id', 'display_name', 'description']);
        });
        Schema::table('permissions', function (Blueprint $table) {
            $table->dropColumn(['group_name', 'display_name', 'sort']);
        });
    }
};
