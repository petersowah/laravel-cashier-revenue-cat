<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('cashier-revenue-cat.database.subscriptions_table', 'subscriptions'), function (Blueprint $table) {
            $table->id();
            $table->morphs('billable');
            $table->string('name');
            $table->string('revenuecat_id')->nullable()->unique();
            $table->string('store_subscription_id')->nullable()->unique();
            $table->string('product_id')->nullable();
            $table->string('status');
            $table->string('store')->nullable();
            $table->string('environment')->nullable();
            $table->string('price')->nullable();
            $table->string('currency', 3)->nullable();
            $table->timestamp('current_period_started_at')->nullable();
            $table->timestamp('current_period_ended_at')->nullable();
            $table->timestamp('trial_started_at')->nullable();
            $table->timestamp('trial_ended_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('resumed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['billable_type', 'billable_id', 'status']);
            $table->index('current_period_ended_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('cashier-revenue-cat.database.subscriptions_table', 'subscriptions'));
    }
};
