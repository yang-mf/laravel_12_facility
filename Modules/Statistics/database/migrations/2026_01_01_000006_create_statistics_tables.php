<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_store_stats', function (Blueprint $table) {
            $table->id();
            $table->date('stat_date');
            $table->unsignedBigInteger('store_id');
            $table->unsignedInteger('published_count')->default(0);
            $table->unsignedInteger('sold_count')->default(0);
            $table->decimal('sold_amount', 10, 2)->default(0.00);
            $table->unsignedInteger('audit_reject_count')->default(0);
            $table->unsignedInteger('on_sale_count_end')->default(0);
            $table->decimal('on_sale_amount_end', 10, 2)->default(0.00);
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedInteger('call_or_copy_count')->default(0);
            $table->unsignedInteger('nav_click_count')->default(0);
            $table->unsignedInteger('cart_prompt_count')->default(0);
            $table->timestamps();

            $table->unique(['stat_date', 'store_id'], 'uk_date_store');
        });

        Schema::create('store_lead_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->string('event_type', 32);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['store_id', 'event_type', 'created_at'], 'idx_store_event_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_lead_events');
        Schema::dropIfExists('daily_store_stats');
    }
};
