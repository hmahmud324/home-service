<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->string('method', 20);
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->string('status', 30)->default('paid');
            $table->foreignId('collected_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('paid_at');
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('cash','bkash','nagad','card'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('pending','paid','failed','refunded','partially_refunded'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount >= 0)');

        Schema::create('provider_wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('service_providers')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 30);
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->string('reference', 120)->unique();
            $table->text('description')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['provider_id', 'created_at']);
        });

        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_type_check CHECK (type IN ('commission_due','commission_settlement'))");
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_amount_check CHECK ((type = 'commission_due' AND amount > 0) OR (type = 'commission_settlement' AND amount < 0))");

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_apply_provider_wallet_transaction() RETURNS trigger AS $$
BEGIN
    UPDATE service_providers
    SET wallet_balance = wallet_balance + NEW.amount,
        updated_at = clock_timestamp()
    WHERE id = NEW.provider_id;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_block_provider_wallet_transaction_changes() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'provider_wallet_transactions is append-only';
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared('CREATE TRIGGER trg_provider_wallet_transactions_apply AFTER INSERT ON provider_wallet_transactions FOR EACH ROW EXECUTE FUNCTION hs_apply_provider_wallet_transaction()');
        DB::unprepared('CREATE TRIGGER trg_provider_wallet_transactions_append_only BEFORE UPDATE OR DELETE ON provider_wallet_transactions FOR EACH ROW EXECUTE FUNCTION hs_block_provider_wallet_transaction_changes()');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_provider_wallet_transactions_append_only ON provider_wallet_transactions');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_provider_wallet_transactions_apply ON provider_wallet_transactions');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_block_provider_wallet_transaction_changes()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_apply_provider_wallet_transaction()');

        Schema::dropIfExists('provider_wallet_transactions');
        Schema::dropIfExists('payments');
    }
};
