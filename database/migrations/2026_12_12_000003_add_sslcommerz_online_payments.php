<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_method', 20)->default('cash');
        });

        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_method_check CHECK (payment_method IN ('cash','sslcommerz'))");

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('collected_by_user_id')->nullable()->change();
            $table->timestampTz('paid_at')->nullable()->change();
            $table->string('gateway_reference', 120)->nullable()->unique();
            $table->string('gateway_validation_id', 120)->nullable()->unique();
        });

        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_method_check');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('cash','bkash','nagad','card','sslcommerz'))");

        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('gateway', 30);
            $table->string('transaction_id', 30)->unique();
            $table->string('status', 20)->default('pending');
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->text('checkout_url')->nullable();
            $table->string('validation_id', 120)->nullable();
            $table->string('bank_transaction_id', 120)->nullable();
            $table->jsonb('safe_response')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();

            $table->index(['payment_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        DB::statement("ALTER TABLE payment_attempts ADD CONSTRAINT payment_attempts_gateway_check CHECK (gateway = 'sslcommerz')");
        DB::statement("ALTER TABLE payment_attempts ADD CONSTRAINT payment_attempts_status_check CHECK (status IN ('pending','paid','failed','cancelled','expired'))");
        DB::statement('ALTER TABLE payment_attempts ADD CONSTRAINT payment_attempts_amount_check CHECK (amount > 0)');
        DB::statement("CREATE UNIQUE INDEX payment_attempts_one_pending_per_payment ON payment_attempts (payment_id) WHERE status = 'pending'");

        Schema::create('gateway_refund_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_attempt_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by_admin_id')->constrained('users')->restrictOnDelete();
            $table->uuid('idempotency_key');
            $table->decimal('amount', 12, 2);
            $table->decimal('commissionable_amount', 12, 2)->default(0);
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->string('refund_reference', 120)->nullable();
            $table->jsonb('safe_response')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->nullable();

            $table->unique(['payment_id', 'idempotency_key']);
            $table->index(['status', 'created_at']);
        });

        DB::statement("ALTER TABLE gateway_refund_attempts ADD CONSTRAINT gateway_refund_attempts_status_check CHECK (status IN ('pending','succeeded','failed'))");
        DB::statement('ALTER TABLE gateway_refund_attempts ADD CONSTRAINT gateway_refund_attempts_amount_check CHECK (amount > 0 AND commissionable_amount >= 0 AND commissionable_amount <= amount)');
        DB::statement("CREATE UNIQUE INDEX gateway_refund_one_pending_per_transaction ON gateway_refund_attempts (payment_attempt_id) WHERE status = 'pending'");
        DB::statement('ALTER TABLE payment_refunds ADD COLUMN gateway_refund_reference varchar(120) NULL');
        DB::statement('ALTER TABLE payment_refunds ADD COLUMN payment_attempt_id bigint NULL REFERENCES payment_attempts(id) ON DELETE RESTRICT');
        DB::statement('CREATE UNIQUE INDEX payment_refunds_gateway_reference_unique ON payment_refunds (gateway_refund_reference) WHERE gateway_refund_reference IS NOT NULL');
    }

    public function down(): void
    {
        if (DB::table('payment_attempts')->exists()
            || DB::table('gateway_refund_attempts')->exists()
            || DB::table('payments')->where('method', 'sslcommerz')->exists()) {
            throw new RuntimeException('Cannot roll back persisted SSLCOMMERZ payment history.');
        }

        DB::statement('DROP INDEX IF EXISTS payment_refunds_gateway_reference_unique');
        DB::statement('DROP INDEX IF EXISTS gateway_refund_one_pending_per_transaction');
        DB::statement('ALTER TABLE payment_refunds DROP COLUMN payment_attempt_id');
        DB::statement('ALTER TABLE payment_refunds DROP COLUMN gateway_refund_reference');
        Schema::dropIfExists('gateway_refund_attempts');
        Schema::dropIfExists('payment_attempts');

        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_method_check');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('cash','bkash','nagad','card'))");
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['gateway_reference']);
            $table->dropUnique(['gateway_validation_id']);
            $table->dropColumn(['gateway_reference', 'gateway_validation_id']);
            $table->foreignId('collected_by_user_id')->nullable(false)->change();
            $table->timestampTz('paid_at')->nullable(false)->change();
        });

        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_payment_method_check');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('payment_method');
        });
    }
};
