<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->default(0)->comment('父级ID，一级为0');
            $table->unsignedTinyInteger('level')->comment('1=品类 2=品牌 3=型号');
            $table->string('name', 100);
            $table->string('icon', 255)->default('');
            $table->string('path', 100)->default('0/')->comment('物化路径 如 0/1/101/');
            $table->unsignedInteger('sort')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['parent_id', 'level', 'sort']);
            $table->index('path');
        });

        Schema::create('category_attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id')->comment('绑定一级分类ID');
            $table->string('name', 50);
            $table->string('code', 50);
            $table->string('input_type', 20)->comment('select|text|number');
            $table->string('unit', 20)->default('');
            $table->boolean('is_required')->default(false);
            $table->boolean('is_filterable')->default(false)->comment('是否出现在前台属性筛选');
            $table->boolean('is_card_highlight')->default(false)->comment('是否高亮在商品卡片副标题');
            $table->boolean('is_detail_visible')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();

            $table->unique(['category_id', 'code']);
            $table->index(['category_id', 'status', 'sort']);
        });

        Schema::create('category_attribute_options', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attribute_id');
            $table->string('label', 64);
            $table->unsignedInteger('sort')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();

            $table->foreign('attribute_id')->references('id')->on('category_attributes')->cascadeOnDelete();
            $table->index(['attribute_id', 'status', 'sort']);
        });

        Schema::create('condition_grades', function (Blueprint $table) {
            $table->id();
            $table->string('name', 32);
            $table->string('badge_color', 16)->default('#EA580C');
            $table->unsignedInteger('sort')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('home_quick_entries', function (Blueprint $table) {
            $table->id();
            $table->string('title', 32);
            $table->string('image', 255)->default('');
            $table->string('accent_bg', 16)->default('#F8FAFC');
            $table->json('filter_payload')->comment('筛选条件JSON');
            $table->unsignedInteger('sort')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_quick_entries');
        Schema::dropIfExists('condition_grades');
        Schema::dropIfExists('category_attribute_options');
        Schema::dropIfExists('category_attributes');
        Schema::dropIfExists('categories');
    }
};
