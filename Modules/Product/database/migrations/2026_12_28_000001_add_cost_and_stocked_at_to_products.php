<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'cost_price')) {
                $table->decimal('cost_price', 10, 2)
                    ->nullable()
                    ->after('price_peer')
                    ->comment('成本价格（仅门店内部有权限账号可见，严禁对外分享暴露）');
            }
            if (! Schema::hasColumn('products', 'stocked_at')) {
                $table->dateTime('stocked_at')
                    ->nullable()
                    ->after('sold_price')
                    ->comment('入库时间（上传可选，默认当前时间，不可大于当前时间）');
            }
        });

        // 为历史商品回填入库时间，确保已入库天数与库龄统计准确
        DB::table('products')
            ->whereNull('stocked_at')
            ->update(['stocked_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);

        Schema::table('products', function (Blueprint $table) {
            $table->index(['store_id', 'status', 'stocked_at'], 'idx_store_status_stocked');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('idx_store_status_stocked');
            if (Schema::hasColumn('products', 'stocked_at')) {
                $table->dropColumn('stocked_at');
            }
            if (Schema::hasColumn('products', 'cost_price')) {
                $table->dropColumn('cost_price');
            }
        });
    }
};
