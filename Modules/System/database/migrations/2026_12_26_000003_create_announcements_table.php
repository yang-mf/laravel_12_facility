<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id')->nullable()->comment('NULL=平台全站公告，>0=指定门店公告');
            $table->string('title', 120);
            $table->text('content')->nullable();
            $table->string('image', 500)->nullable();
            $table->boolean('is_pinned')->default(false)->comment('是否置顶');
            $table->timestamp('start_at')->nullable()->comment('生效开始时间（为空不限制）');
            $table->timestamp('end_at')->nullable()->comment('生效结束时间（为空不限制）');
            $table->unsignedTinyInteger('status')->default(1)->comment('1=发布 0=停用');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('created_by_name', 50)->default('');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['store_id', 'status', 'is_pinned', 'id'], 'idx_ann_store_query');
            $table->index(['status', 'start_at', 'end_at'], 'idx_ann_active_window');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
    }
};
