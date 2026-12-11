<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique(); // stored normalized (uppercase)
            $table->string('description')->nullable();
            $table->string('discount_type', 20);
            $table->decimal('discount_value', 12, 2);
            $table->decimal('minimum_order_amount', 12, 2)->default(0);
            $table->decimal('maximum_discount_amount', 12, 2)->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->unsignedInteger('global_usage_limit')->nullable();
            $table->unsignedInteger('per_customer_usage_limit')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_type_check CHECK (discount_type IN ('fixed','percentage'))");
        DB::statement('ALTER TABLE coupons ADD CONSTRAINT coupons_value_check CHECK (discount_value > 0)');
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_percentage_check CHECK (discount_type <> 'percentage' OR discount_value <= 100)");
        DB::statement('ALTER TABLE coupons ADD CONSTRAINT coupons_minimum_check CHECK (minimum_order_amount >= 0)');
        DB::statement('ALTER TABLE coupons ADD CONSTRAINT coupons_max_discount_check CHECK (maximum_discount_amount IS NULL OR maximum_discount_amount > 0)');
        DB::statement('ALTER TABLE coupons ADD CONSTRAINT coupons_dates_check CHECK (starts_at IS NULL OR expires_at IS NULL OR expires_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
    }
};
