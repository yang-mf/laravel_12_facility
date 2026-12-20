<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('spu_code', 40)->default('');
            $table->string('imei', 64)->comment('完整 IMEI/SN，前台脱敏展示');
            $table->char('imei_last4', 4)->comment('IMEI 后4位');
            $table->string('active_imei_key', 100)->nullable()->unique()->comment('非已售状态下为 {store_id}:{imei}，已售/删除置NULL支持二次回收');
            $table->string('title', 150);
            $table->string('subtitle', 100)->default('');
            $table->unsignedBigInteger('category_l1_id');
            $table->unsignedBigInteger('category_l2_id');
            $table->unsignedBigInteger('category_l3_id');
            $table->unsignedTinyInteger('device_type')->default(1)->comment('1=二手 2=新机');
            $table->unsignedBigInteger('condition_grade_id')->nullable();
            $table->decimal('price_peer', 10, 2)->comment('同行价（唯一展示价）');
            $table->decimal('sold_price', 10, 2)->nullable()->comment('实际成交价');
            $table->string('cover_image', 255)->default('');
            $table->json('images')->nullable()->comment('实拍图URL有序数组');
            $table->json('custom_attrs')->nullable()->comment('门店自定义特殊属性，展示时统一排在最后');
            $table->json('specs_snapshot')->nullable()->comment('详情页参数网格快照');
            $table->string('remark', 500)->default('');
            $table->unsignedTinyInteger('status')->default(0)->comment('0=草稿 1=待审核 2=在售 3=驳回 4=已售 5=已下架');
            $table->boolean('forced_off_shelf')->default(false)->comment('是否平台强制下架');
            $table->string('reject_reason', 255)->nullable();
            $table->boolean('has_sensitive_hit')->default(false);
            $table->json('sensitive_keywords')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('audited_at')->nullable();
            $table->unsignedBigInteger('audited_by')->nullable();
            $table->string('audited_by_name', 50)->nullable();
            $table->unsignedTinyInteger('publish_source')->default(1)->comment('1=PC后台 2=小程序工作台');
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedInteger('contact_click_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('created_by_name', 50)->default('');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['store_id', 'status', 'category_l1_id', 'category_l2_id', 'category_l3_id', 'price_peer'], 'idx_list_query');
            $table->index(['store_id', 'status', 'device_type', 'condition_grade_id'], 'idx_filter_type');
            $table->index(['store_id', 'imei_last4'], 'idx_imei_last4');
            $table->index(['status', 'submitted_at'], 'idx_audit_queue');
            $table->index(['store_id', 'status', 'published_at'], 'idx_sort_pub');
        });

        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('attribute_id');
            $table->unsignedBigInteger('option_id')->nullable();
            $table->string('value_text', 100)->nullable();
            $table->decimal('value_number', 12, 2)->nullable();
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->index(['attribute_id', 'option_id', 'product_id'], 'idx_attr_filter');
        });

        Schema::create('product_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('store_id');
            $table->string('submitter_name', 50)->default('');
            $table->string('auditor_name', 50)->nullable();
            $table->string('action', 32)->comment('submit|approve|reject|force_off_shelf|auto_resubmit_on_edit');
            $table->string('reason', 255)->nullable();
            $table->json('snapshot_json')->comment('送审/审核时的图文参数快照');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['product_id', 'created_at']);
            $table->index(['store_id', 'action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_audit_logs');
        Schema::dropIfExists('product_attribute_values');
        Schema::dropIfExists('products');
    }
};
