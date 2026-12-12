<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
            $table->index(['role', 'is_active']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->timestampTz('refunded_at')->nullable();
        });

        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignId('created_by_admin_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->decimal('commissionable_amount', 12, 2)->default(0);
            $table->decimal('commission_reversed_amount', 12, 2)->default(0);
            $table->uuid('idempotency_key');
            $table->text('reason');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['payment_id', 'idempotency_key']);
            $table->index(['payment_id', 'created_at']);
        });

        DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_commissionable_check CHECK (commissionable_amount >= 0 AND commissionable_amount <= amount)');
        DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_commission_reversed_check CHECK (commission_reversed_amount >= 0 AND commission_reversed_amount <= commissionable_amount)');
        DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_reason_check CHECK (char_length(btrim(reason)) BETWEEN 1 AND 1000)');

        DB::statement('ALTER TABLE provider_wallet_transactions DROP CONSTRAINT provider_wallet_transactions_type_check');
        DB::statement('ALTER TABLE provider_wallet_transactions DROP CONSTRAINT provider_wallet_transactions_amount_check');
        DB::statement('ALTER TABLE provider_wallet_transactions DROP CONSTRAINT provider_wallet_transactions_order_check');
        DB::statement('ALTER TABLE provider_wallet_transactions DROP CONSTRAINT provider_wallet_transactions_settlement_details_check');
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_type_check CHECK (type IN ('commission_due','commission_settlement','commission_refund'))");
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_amount_check CHECK ((type = 'commission_due' AND amount > 0) OR (type IN ('commission_settlement','commission_refund') AND amount < 0))");
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_order_check CHECK ((type IN ('commission_due','commission_refund') AND order_id IS NOT NULL) OR (type = 'commission_settlement' AND order_id IS NULL))");
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_settlement_details_check CHECK ((type IN ('commission_due','commission_refund') AND settlement_method IS NULL AND external_reference IS NULL) OR (type = 'commission_settlement' AND settlement_method IS NOT NULL AND settlement_method IN ('cash','bank_transfer','mobile_money') AND (settlement_method = 'cash' OR external_reference IS NOT NULL)))");

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_apply_provider_wallet_transaction() RETURNS trigger AS $$
BEGIN
    UPDATE service_providers
    SET wallet_balance = wallet_balance + NEW.amount,
        updated_at = clock_timestamp()
    WHERE id = NEW.provider_id
      AND (NEW.type = 'commission_refund' OR wallet_balance + NEW.amount >= 0);

    IF NOT FOUND THEN
        RAISE EXCEPTION 'provider commission balance cannot be negative or reference a missing provider';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        Schema::create('admin_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_admin_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 160);
            $table->string('subject_type', 120)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->jsonb('details')->nullable();
            $table->string('method', 10);
            $table->unsignedSmallInteger('response_status');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['actor_admin_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_guard_admin_activity_log() RETURNS trigger AS $$
DECLARE
    v_actor bigint;
BEGIN
    v_actor := NULLIF(current_setting('app.current_user_id', true), '')::bigint;
    IF v_actor IS NULL
        OR NEW.actor_admin_id <> v_actor
        OR NOT EXISTS (SELECT 1 FROM users WHERE id = v_actor AND role = 'admin' AND is_active) THEN
        RAISE EXCEPTION 'admin activity must be recorded by the active authenticated admin';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_guard_payment_refund() RETURNS trigger AS $$
DECLARE
    v_actor bigint;
BEGIN
    v_actor := NULLIF(current_setting('app.current_user_id', true), '')::bigint;
    IF v_actor IS NULL
        OR NEW.created_by_admin_id <> v_actor
        OR NOT EXISTS (SELECT 1 FROM users WHERE id = v_actor AND role = 'admin' AND is_active) THEN
        RAISE EXCEPTION 'payment refunds must be recorded by the active authenticated admin';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_block_admin_history_changes() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'admin audit and refund history is append-only';
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared('CREATE TRIGGER trg_admin_activity_logs_guard BEFORE INSERT ON admin_activity_logs FOR EACH ROW EXECUTE FUNCTION hs_guard_admin_activity_log()');
        DB::unprepared('CREATE TRIGGER trg_admin_activity_logs_append_only BEFORE UPDATE OR DELETE ON admin_activity_logs FOR EACH ROW EXECUTE FUNCTION hs_block_admin_history_changes()');
        DB::unprepared('CREATE TRIGGER trg_payment_refunds_guard BEFORE INSERT ON payment_refunds FOR EACH ROW EXECUTE FUNCTION hs_guard_payment_refund()');
        DB::unprepared('CREATE TRIGGER trg_payment_refunds_append_only BEFORE UPDATE OR DELETE ON payment_refunds FOR EACH ROW EXECUTE FUNCTION hs_block_admin_history_changes()');
    }

    public function down(): void
    {
        if (DB::table('admin_activity_logs')->exists()
            || DB::table('payment_refunds')->exists()
            || DB::table('provider_wallet_transactions')->where('type', 'commission_refund')->exists()
            || DB::table('users')->where('is_active', false)->exists()) {
            throw new RuntimeException('Cannot roll back admin, refund, or commission-reversal history.');
        }

        DB::unprepared('DROP TRIGGER IF EXISTS trg_payment_refunds_append_only ON payment_refunds');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_payment_refunds_guard ON payment_refunds');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_admin_activity_logs_append_only ON admin_activity_logs');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_admin_activity_logs_guard ON admin_activity_logs');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_block_admin_history_changes()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_guard_payment_refund()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_guard_admin_activity_log()');

        Schema::dropIfExists('admin_activity_logs');
        Schema::dropIfExists('payment_refunds');
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('refunded_at');
        });

        DB::statement('ALTER TABLE provider_wallet_transactions DROP CONSTRAINT provider_wallet_transactions_type_check');
        DB::statement('ALTER TABLE provider_wallet_transactions DROP CONSTRAINT provider_wallet_transactions_amount_check');
        DB::statement('ALTER TABLE provider_wallet_transactions DROP CONSTRAINT provider_wallet_transactions_order_check');
        DB::statement('ALTER TABLE provider_wallet_transactions DROP CONSTRAINT provider_wallet_transactions_settlement_details_check');
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_type_check CHECK (type IN ('commission_due','commission_settlement'))");
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_amount_check CHECK ((type = 'commission_due' AND amount > 0) OR (type = 'commission_settlement' AND amount < 0))");
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_order_check CHECK ((type = 'commission_due' AND order_id IS NOT NULL) OR (type = 'commission_settlement' AND order_id IS NULL))");
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_settlement_details_check CHECK ((type = 'commission_due' AND settlement_method IS NULL AND external_reference IS NULL) OR (type = 'commission_settlement' AND settlement_method IS NOT NULL AND settlement_method IN ('cash','bank_transfer','mobile_money') AND (settlement_method = 'cash' OR external_reference IS NOT NULL)))");

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_apply_provider_wallet_transaction() RETURNS trigger AS $$
BEGIN
    UPDATE service_providers
    SET wallet_balance = wallet_balance + NEW.amount,
        updated_at = clock_timestamp()
    WHERE id = NEW.provider_id
      AND wallet_balance + NEW.amount >= 0;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'provider commission balance cannot be negative';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'is_active']);
            $table->dropColumn('is_active');
        });
    }
};
