<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 30)->unique();
            $table->uuid('idempotency_key')->nullable();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('customer_address_id')->constrained('customer_addresses')->restrictOnDelete();
            $table->foreignId('service_area_id')->constrained('service_areas')->restrictOnDelete();
            // Immutable copy of the address at booking time (spec gotcha 6).
            $table->jsonb('address_snapshot');
            $table->foreignId('provider_id')->nullable()->constrained('service_providers')->restrictOnDelete();
            $table->foreignId('time_slot_id')->constrained('time_slots')->restrictOnDelete();
            $table->date('scheduled_date');
            $table->string('status', 30)->default('pending');
            $table->foreignId('coupon_id')->nullable()->constrained('coupons')->restrictOnDelete();
            $table->char('currency', 3)->default('BDT');
            // subtotal, total_amount and platform_commission are maintained by database triggers.
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('platform_commission', 12, 2)->default(0);
            $table->decimal('commission_rate_snapshot', 5, 2)->default(0);
            $table->text('customer_notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampTz('assigned_at')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['customer_id', 'idempotency_key']);
            $table->index('customer_id');
            $table->index('provider_id');
            $table->index('status');
            $table->index('scheduled_date');
            $table->index('time_slot_id');
            $table->index(['service_area_id', 'scheduled_date', 'time_slot_id']);
        });

        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (status IN ('pending','assigned','accepted','in_progress','completed','cancelled','reassignment_required'))");
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_check CHECK (subtotal >= 0 AND discount_amount >= 0 AND total_amount >= 0 AND platform_commission >= 0)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_commission_rate_check CHECK (commission_rate_snapshot BETWEEN 0 AND 100)');

        // MVP capacity rule: one provider cannot hold two live jobs in the same date + slot (spec 4.6).
        // Replace with a capacity/overlap model if durations or multi-job slots are introduced.
        DB::statement("CREATE UNIQUE INDEX orders_provider_slot_active_unique ON orders (provider_id, scheduled_date, time_slot_id) WHERE provider_id IS NOT NULL AND status IN ('assigned','accepted','in_progress')");

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->string('service_name');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price_snapshot', 12, 2);
            $table->decimal('visiting_fee_snapshot', 12, 2)->default(0);
            // Deterministic and database-computed: quantity * unit price + one visiting fee per line.
            $table->decimal('line_subtotal', 12, 2)->storedAs('quantity * unit_price_snapshot + visiting_fee_snapshot');
            $table->timestampsTz();

            $table->index('order_id');
        });

        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_prices_check CHECK (unit_price_snapshot >= 0 AND visiting_fee_snapshot >= 0)');

        Schema::create('order_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('old_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['order_id', 'created_at']);
        });

        Schema::create('order_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('provider_id')->constrained('service_providers')->restrictOnDelete();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('assigned_at');
            $table->timestampTz('ended_at')->nullable();
            $table->string('end_reason', 30)->nullable(); // rejected | reassigned | cancelled | completed
            $table->text('note')->nullable();
            $table->timestampsTz();

            $table->index(['order_id', 'assigned_at']);
            $table->index('provider_id');
        });

        Schema::create('coupon_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->decimal('discount_amount', 12, 2);
            $table->string('status', 20)->default('applied');
            $table->timestampTz('used_at');
            $table->timestampsTz();

            $table->index('coupon_id');
            $table->index('customer_id');
        });

        DB::statement("ALTER TABLE coupon_usage ADD CONSTRAINT coupon_usage_status_check CHECK (status IN ('applied','reversed'))");
        DB::statement('ALTER TABLE coupon_usage ADD CONSTRAINT coupon_usage_discount_check CHECK (discount_amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_usage');
        Schema::dropIfExists('order_assignments');
        Schema::dropIfExists('order_status_logs');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
