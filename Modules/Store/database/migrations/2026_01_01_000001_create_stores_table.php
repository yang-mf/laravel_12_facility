<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique()->comment('门店唯一编码（创建后不可改）');
            $table->string('name', 100)->comment('门店名称');
            $table->string('logo', 255)->nullable()->comment('门头图 / Logo');
            $table->string('contact_name', 50)->nullable()->comment('联系人姓名');
            $table->string('contact_phone', 30)->comment('联系电话（小程序弹窗展示与复制）');
            $table->string('contact_wechat', 64)->nullable()->comment('微信号（选填）');
            $table->string('province', 50)->default('');
            $table->string('city', 50)->default('');
            $table->string('district', 50)->default('');
            $table->string('address', 255)->default('')->comment('详细地址');
            $table->decimal('latitude', 10, 7)->nullable()->comment('纬度（地图导航）');
            $table->decimal('longitude', 10, 7)->nullable()->comment('经度（地图导航）');
            $table->string('business_hours', 100)->default('10:00-21:00');
            $table->unsignedInteger('on_sale_count')->default(0)->comment('在售商品缓存数');
            $table->boolean('watermark_enabled')->default(false)->comment('实拍图水印开关');
            $table->string('watermark_text', 50)->default('');
            $table->boolean('skip_audit')->default(false)->comment('是否免审白名单（默认必审）');
            $table->timestamp('expires_at')->nullable()->comment('有效期截止时间，NULL=长期有效');
            $table->unsignedTinyInteger('status')->default(1)->comment('1=启用 0=禁用');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
