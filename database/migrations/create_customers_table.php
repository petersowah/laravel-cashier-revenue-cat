<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('cashier-revenue-cat.database.customers_table', 'customers'), function (Blueprint $table) {
            $table->id();
            $table->morphs('billable');
            $table->string('revenuecat_id')->unique();
            $table->string('email')->nullable();
            $table->string('display_name')->nullable();
            $table->string('phone_number')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('cashier-revenue-cat.database.customers_table', 'customers'));
    }
};
