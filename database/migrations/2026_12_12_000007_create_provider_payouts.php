<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('service_providers')->restrictOnDelete();
            $table->foreignId('created_by_admin_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->string('method', 30);
            $table->string('status', 20)->default('pending');
            $table->string('external_reference', 120)->nullable();
            $table->uuid('idempotency_key')->unique();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['method', 'external_reference']);
            $table->index(['provider_id', 'status', 'created_at']);
        });

        DB::statement('ALTER TABLE provider_payouts ADD CONSTRAINT provider_payouts_amount_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE provider_payouts ADD CONSTRAINT provider_payouts_method_check CHECK (method IN ('bank_transfer','mobile_money'))");
        DB::statement("ALTER TABLE provider_payouts ADD CONSTRAINT provider_payouts_status_check CHECK ((status = 'pending' AND external_reference IS NULL AND paid_at IS NULL AND failed_at IS NULL) OR (status = 'paid' AND external_reference IS NOT NULL AND paid_at IS NOT NULL AND failed_at IS NULL) OR (status = 'failed' AND external_reference IS NULL AND paid_at IS NULL AND failed_at IS NOT NULL))");

        Schema::create('provider_payout_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_payout_id')->constrained('provider_payouts')->restrictOnDelete();
            $table->foreignId('actor_admin_id')->constrained('users')->restrictOnDelete();
            $table->string('event_type', 30);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reference', 120)->nullable();
            $table->decimal('amount', 12, 2);
            $table->text('note')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['provider_payout_id', 'created_at']);
        });

        DB::statement("ALTER TABLE provider_payout_events ADD CONSTRAINT provider_payout_events_type_check CHECK (event_type IN ('initiated','paid','failed','return_recorded'))");
        DB::statement("ALTER TABLE provider_payout_events ADD CONSTRAINT provider_payout_events_status_check CHECK ((from_status IS NULL OR from_status IN ('pending','paid','failed')) AND to_status IN ('pending','paid','failed'))");
        DB::statement('ALTER TABLE provider_payout_events ADD CONSTRAINT provider_payout_events_amount_check CHECK (amount > 0)');

        Schema::create('provider_payout_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_payout_id')->constrained('provider_payouts')->restrictOnDelete();
            $table->foreignId('created_by_admin_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('external_reference', 120)->unique();
            $table->uuid('idempotency_key')->unique();
            $table->text('reason');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['provider_payout_id', 'created_at']);
        });

        DB::statement('ALTER TABLE provider_payout_returns ADD CONSTRAINT provider_payout_returns_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE provider_payout_returns ADD CONSTRAINT provider_payout_returns_reason_check CHECK (char_length(btrim(reason)) BETWEEN 1 AND 1000)');

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_log_provider_payout_change() RETURNS trigger AS $$
DECLARE
    v_actor bigint;
    v_note text;
    v_event_type text;
    v_reference text;
BEGIN
    v_actor := NULLIF(current_setting('app.current_user_id', true), '')::bigint;
    v_note := NULLIF(current_setting('app.status_reason', true), '');

    IF v_actor IS NULL OR NOT EXISTS (SELECT 1 FROM users WHERE id = v_actor AND role = 'admin') THEN
        RAISE EXCEPTION 'provider payouts require an admin audit actor';
    END IF;

    IF TG_OP = 'INSERT' THEN
        IF NEW.created_by_admin_id IS DISTINCT FROM v_actor OR NEW.status <> 'pending' THEN
            RAISE EXCEPTION 'provider payouts must be initiated by an admin as pending';
        END IF;

        INSERT INTO provider_payout_events (
            provider_payout_id, actor_admin_id, event_type, from_status, to_status, reference, amount, note, created_at
        ) VALUES (
            NEW.id, v_actor, 'initiated', NULL, NEW.status, NULL, NEW.amount, v_note, clock_timestamp()
        );
        RETURN NEW;
    END IF;

    IF NEW.provider_id IS DISTINCT FROM OLD.provider_id
        OR NEW.created_by_admin_id IS DISTINCT FROM OLD.created_by_admin_id
        OR NEW.amount IS DISTINCT FROM OLD.amount
        OR NEW.currency IS DISTINCT FROM OLD.currency
        OR NEW.method IS DISTINCT FROM OLD.method
        OR NEW.idempotency_key IS DISTINCT FROM OLD.idempotency_key
        OR NEW.created_at IS DISTINCT FROM OLD.created_at THEN
        RAISE EXCEPTION 'provider payout details cannot be changed';
    END IF;

    IF OLD.status = 'pending' AND NEW.status = 'paid'
        AND NEW.external_reference IS NOT NULL
        AND NEW.paid_at IS NOT NULL
        AND NEW.failed_at IS NULL THEN
        v_event_type := 'paid';
        v_reference := NEW.external_reference;
    ELSIF OLD.status = 'pending' AND NEW.status = 'failed'
        AND NEW.external_reference IS NULL
        AND NEW.paid_at IS NULL
        AND NEW.failed_at IS NOT NULL
        AND v_note IS NOT NULL THEN
        v_event_type := 'failed';
        v_reference := NULL;
    ELSE
        RAISE EXCEPTION 'invalid provider payout status transition';
    END IF;

    INSERT INTO provider_payout_events (
        provider_payout_id, actor_admin_id, event_type, from_status, to_status, reference, amount, note, created_at
    ) VALUES (
        NEW.id, v_actor, v_event_type, OLD.status, NEW.status, v_reference, NEW.amount, v_note, clock_timestamp()
    );

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_check_provider_payout_return() RETURNS trigger AS $$
DECLARE
    v_actor bigint;
    v_status text;
    v_payout_amount numeric(12,2);
    v_returned_amount numeric(12,2);
BEGIN
    v_actor := NULLIF(current_setting('app.current_user_id', true), '')::bigint;

    IF v_actor IS NULL OR NOT EXISTS (
        SELECT 1 FROM users WHERE id = v_actor AND role = 'admin'
    ) OR NEW.created_by_admin_id IS DISTINCT FROM v_actor THEN
        RAISE EXCEPTION 'provider payout returns require an admin audit actor';
    END IF;

    SELECT status, amount INTO v_status, v_payout_amount
    FROM provider_payouts
    WHERE id = NEW.provider_payout_id
    FOR UPDATE;

    IF v_status <> 'paid' THEN
        RAISE EXCEPTION 'only paid provider payouts can be returned';
    END IF;

    SELECT COALESCE(SUM(amount), 0) INTO v_returned_amount
    FROM provider_payout_returns
    WHERE provider_payout_id = NEW.provider_payout_id;

    IF NEW.amount > v_payout_amount - v_returned_amount THEN
        RAISE EXCEPTION 'provider payout returns cannot exceed the paid amount';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_log_provider_payout_return() RETURNS trigger AS $$
DECLARE
    v_actor bigint;
    v_payout_status text;
BEGIN
    v_actor := NULLIF(current_setting('app.current_user_id', true), '')::bigint;
    SELECT status INTO v_payout_status FROM provider_payouts WHERE id = NEW.provider_payout_id;

    INSERT INTO provider_payout_events (
        provider_payout_id, actor_admin_id, event_type, from_status, to_status, reference, amount, note, created_at
    ) VALUES (
        NEW.provider_payout_id, v_actor, 'return_recorded', v_payout_status, v_payout_status,
        NEW.external_reference, NEW.amount, NEW.reason, clock_timestamp()
    );

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_block_provider_payout_history_changes() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'provider payout history is append-only';
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared('CREATE TRIGGER trg_provider_payouts_audit AFTER INSERT OR UPDATE ON provider_payouts FOR EACH ROW EXECUTE FUNCTION hs_log_provider_payout_change()');
        DB::unprepared('CREATE TRIGGER trg_provider_payout_returns_check BEFORE INSERT ON provider_payout_returns FOR EACH ROW EXECUTE FUNCTION hs_check_provider_payout_return()');
        DB::unprepared('CREATE TRIGGER trg_provider_payout_returns_audit AFTER INSERT ON provider_payout_returns FOR EACH ROW EXECUTE FUNCTION hs_log_provider_payout_return()');
        DB::unprepared('CREATE TRIGGER trg_provider_payout_events_append_only BEFORE UPDATE OR DELETE ON provider_payout_events FOR EACH ROW EXECUTE FUNCTION hs_block_provider_payout_history_changes()');
        DB::unprepared('CREATE TRIGGER trg_provider_payout_returns_append_only BEFORE UPDATE OR DELETE ON provider_payout_returns FOR EACH ROW EXECUTE FUNCTION hs_block_provider_payout_history_changes()');
    }

    public function down(): void
    {
        if (DB::table('provider_payouts')->exists()) {
            throw new RuntimeException('Cannot roll back provider payout history while payout records exist.');
        }

        DB::unprepared('DROP TRIGGER IF EXISTS trg_provider_payout_returns_append_only ON provider_payout_returns');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_provider_payout_events_append_only ON provider_payout_events');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_provider_payout_returns_audit ON provider_payout_returns');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_provider_payout_returns_check ON provider_payout_returns');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_provider_payouts_audit ON provider_payouts');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_block_provider_payout_history_changes()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_log_provider_payout_return()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_check_provider_payout_return()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_log_provider_payout_change()');
        Schema::dropIfExists('provider_payout_returns');
        Schema::dropIfExists('provider_payout_events');
        Schema::dropIfExists('provider_payouts');
    }
};
