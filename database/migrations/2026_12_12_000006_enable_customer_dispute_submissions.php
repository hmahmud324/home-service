<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disputes', function (Blueprint $table) {
            $table->foreignId('opened_by_customer_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE disputes ALTER COLUMN opened_by_admin_id DROP NOT NULL');
        DB::statement('ALTER TABLE disputes ADD CONSTRAINT disputes_opened_by_check CHECK ((opened_by_admin_id IS NOT NULL AND opened_by_customer_id IS NULL) OR (opened_by_admin_id IS NULL AND opened_by_customer_id IS NOT NULL))');

        Schema::table('dispute_events', function (Blueprint $table) {
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        DB::statement('UPDATE dispute_events SET actor_user_id = actor_admin_id');
        DB::statement('ALTER TABLE dispute_events ALTER COLUMN actor_admin_id DROP NOT NULL');
        DB::statement('ALTER TABLE dispute_events ALTER COLUMN actor_user_id SET NOT NULL');
        DB::statement('ALTER TABLE dispute_events ADD CONSTRAINT dispute_events_actor_check CHECK (actor_admin_id IS NULL OR actor_admin_id = actor_user_id)');

        Schema::create('dispute_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained('disputes')->restrictOnDelete();
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('storage_path', 512)->unique();
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->integer('file_size_bytes');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['dispute_id', 'created_at']);
        });

        DB::statement("ALTER TABLE dispute_evidence ADD CONSTRAINT dispute_evidence_mime_check CHECK (mime_type IN ('image/jpeg','image/png','image/webp'))");
        DB::statement('ALTER TABLE dispute_evidence ADD CONSTRAINT dispute_evidence_size_check CHECK (file_size_bytes BETWEEN 1 AND 5242880)');

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_log_dispute_change() RETURNS trigger AS $$
DECLARE
    v_actor bigint;
    v_actor_role text;
    v_admin_actor bigint;
    v_note text;
    v_event_type text;
BEGIN
    v_actor := NULLIF(current_setting('app.current_user_id', true), '')::bigint;
    v_note := NULLIF(current_setting('app.status_reason', true), '');

    IF v_actor IS NULL THEN
        RAISE EXCEPTION 'dispute changes require an audit actor';
    END IF;

    SELECT role INTO v_actor_role FROM users WHERE id = v_actor;

    IF TG_OP = 'INSERT' THEN
        IF v_actor_role = 'admin' THEN
            IF NEW.opened_by_admin_id IS DISTINCT FROM v_actor
                OR NEW.opened_by_customer_id IS NOT NULL THEN
                RAISE EXCEPTION 'admin disputes must identify the opening admin';
            END IF;
            v_admin_actor := v_actor;
        ELSIF v_actor_role = 'customer' THEN
            IF NEW.opened_by_customer_id IS DISTINCT FROM v_actor
                OR NEW.opened_by_admin_id IS NOT NULL THEN
                RAISE EXCEPTION 'customer disputes must identify the opening customer';
            END IF;
            IF NOT EXISTS (
                SELECT 1 FROM orders
                WHERE id = NEW.order_id
                    AND customer_id = v_actor
                    AND status = 'completed'
                    AND completed_at >= clock_timestamp() - INTERVAL '7 days'
            ) THEN
                RAISE EXCEPTION 'customer disputes require their completed order within seven days';
            END IF;
            v_admin_actor := NULL;
        ELSE
            RAISE EXCEPTION 'only admins or the order customer may open disputes';
        END IF;

        IF NEW.assigned_admin_id IS NOT NULL
            AND NOT EXISTS (SELECT 1 FROM users WHERE id = NEW.assigned_admin_id AND role = 'admin') THEN
            RAISE EXCEPTION 'disputes can only be assigned to admins';
        END IF;

        INSERT INTO dispute_events (
            dispute_id, actor_admin_id, actor_user_id, from_assigned_admin_id, to_assigned_admin_id,
            event_type, from_status, to_status, resolution_notes, note, created_at
        ) VALUES (
            NEW.id, v_admin_actor, v_actor, NULL, NEW.assigned_admin_id,
            'opened', NULL, NEW.status, NEW.resolution_notes, v_note, clock_timestamp()
        );
        RETURN NULL;
    END IF;

    IF v_actor_role IS DISTINCT FROM 'admin' THEN
        RAISE EXCEPTION 'disputes can only be managed by admins';
    END IF;

    IF NEW.order_id IS DISTINCT FROM OLD.order_id
        OR NEW.opened_by_admin_id IS DISTINCT FROM OLD.opened_by_admin_id
        OR NEW.opened_by_customer_id IS DISTINCT FROM OLD.opened_by_customer_id
        OR NEW.category IS DISTINCT FROM OLD.category
        OR NEW.description IS DISTINCT FROM OLD.description THEN
        RAISE EXCEPTION 'dispute order and opening details cannot be changed';
    END IF;

    IF NEW.assigned_admin_id IS NOT NULL
        AND NOT EXISTS (SELECT 1 FROM users WHERE id = NEW.assigned_admin_id AND role = 'admin') THEN
        RAISE EXCEPTION 'disputes can only be assigned to admins';
    END IF;

    IF NEW.closed_by_admin_id IS NOT NULL
        AND NOT EXISTS (SELECT 1 FROM users WHERE id = NEW.closed_by_admin_id AND role = 'admin') THEN
        RAISE EXCEPTION 'disputes can only be closed by admins';
    END IF;

    IF OLD.status IS DISTINCT FROM NEW.status THEN
        v_event_type := 'status_changed';
    ELSIF OLD.assigned_admin_id IS DISTINCT FROM NEW.assigned_admin_id THEN
        v_event_type := 'assigned';
    ELSIF OLD.resolution_notes IS DISTINCT FROM NEW.resolution_notes THEN
        v_event_type := 'resolution_updated';
    ELSE
        RETURN NULL;
    END IF;

    INSERT INTO dispute_events (
        dispute_id, actor_admin_id, actor_user_id, from_assigned_admin_id, to_assigned_admin_id,
        event_type, from_status, to_status, resolution_notes, note, created_at
    ) VALUES (
        NEW.id, v_actor, v_actor, OLD.assigned_admin_id, NEW.assigned_admin_id,
        v_event_type, OLD.status, NEW.status, NEW.resolution_notes, v_note, clock_timestamp()
    );

    RETURN NULL;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_check_dispute_evidence() RETURNS trigger AS $$
DECLARE
    v_evidence_count integer;
BEGIN
    PERFORM 1 FROM disputes
        WHERE id = NEW.dispute_id
            AND opened_by_customer_id = NEW.uploaded_by_user_id
        FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'dispute evidence must be submitted by the opening customer';
    END IF;

    SELECT count(*) INTO v_evidence_count
    FROM dispute_evidence
    WHERE dispute_id = NEW.dispute_id;

    IF v_evidence_count >= 5 THEN
        RAISE EXCEPTION 'a dispute may have no more than five evidence images';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_block_dispute_evidence_changes() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'dispute_evidence is append-only';
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared('CREATE TRIGGER trg_dispute_evidence_owner BEFORE INSERT ON dispute_evidence FOR EACH ROW EXECUTE FUNCTION hs_check_dispute_evidence()');
        DB::unprepared('CREATE TRIGGER trg_dispute_evidence_append_only BEFORE UPDATE OR DELETE ON dispute_evidence FOR EACH ROW EXECUTE FUNCTION hs_block_dispute_evidence_changes()');
    }

    public function down(): void
    {
        if (DB::table('disputes')->whereNotNull('opened_by_customer_id')->exists()) {
            throw new RuntimeException('Cannot roll back customer dispute support while customer-submitted cases exist.');
        }

        DB::unprepared('DROP TRIGGER IF EXISTS trg_dispute_evidence_append_only ON dispute_evidence');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_dispute_evidence_owner ON dispute_evidence');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_block_dispute_evidence_changes()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_check_dispute_evidence()');
        Schema::dropIfExists('dispute_evidence');

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_log_dispute_change() RETURNS trigger AS $$
DECLARE
    v_actor bigint;
    v_note text;
    v_event_type text;
BEGIN
    v_actor := NULLIF(current_setting('app.current_user_id', true), '')::bigint;
    v_note := NULLIF(current_setting('app.status_reason', true), '');

    IF v_actor IS NULL THEN
        RAISE EXCEPTION 'dispute changes require an audit actor';
    END IF;

    IF TG_OP = 'INSERT' THEN
        IF NOT EXISTS (SELECT 1 FROM users WHERE id = v_actor AND role = 'admin')
            OR NEW.opened_by_admin_id <> v_actor THEN
            RAISE EXCEPTION 'disputes must be opened by an admin';
        END IF;

        IF NEW.assigned_admin_id IS NOT NULL
            AND NOT EXISTS (SELECT 1 FROM users WHERE id = NEW.assigned_admin_id AND role = 'admin') THEN
            RAISE EXCEPTION 'disputes can only be assigned to admins';
        END IF;

        INSERT INTO dispute_events (
            dispute_id, actor_admin_id, from_assigned_admin_id, to_assigned_admin_id,
            event_type, from_status, to_status, resolution_notes, note, created_at
        ) VALUES (
            NEW.id, v_actor, NULL, NEW.assigned_admin_id,
            'opened', NULL, NEW.status, NEW.resolution_notes, v_note, clock_timestamp()
        );
        RETURN NULL;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM users WHERE id = v_actor AND role = 'admin') THEN
        RAISE EXCEPTION 'disputes can only be managed by admins';
    END IF;

    IF NEW.order_id IS DISTINCT FROM OLD.order_id
        OR NEW.opened_by_admin_id IS DISTINCT FROM OLD.opened_by_admin_id
        OR NEW.category IS DISTINCT FROM OLD.category
        OR NEW.description IS DISTINCT FROM OLD.description THEN
        RAISE EXCEPTION 'dispute order and opening details cannot be changed';
    END IF;

    IF NEW.assigned_admin_id IS NOT NULL
        AND NOT EXISTS (SELECT 1 FROM users WHERE id = NEW.assigned_admin_id AND role = 'admin') THEN
        RAISE EXCEPTION 'disputes can only be assigned to admins';
    END IF;

    IF NEW.closed_by_admin_id IS NOT NULL
        AND NOT EXISTS (SELECT 1 FROM users WHERE id = NEW.closed_by_admin_id AND role = 'admin') THEN
        RAISE EXCEPTION 'disputes can only be closed by admins';
    END IF;

    IF OLD.status IS DISTINCT FROM NEW.status THEN
        v_event_type := 'status_changed';
    ELSIF OLD.assigned_admin_id IS DISTINCT FROM NEW.assigned_admin_id THEN
        v_event_type := 'assigned';
    ELSIF OLD.resolution_notes IS DISTINCT FROM NEW.resolution_notes THEN
        v_event_type := 'resolution_updated';
    ELSE
        RETURN NULL;
    END IF;

    INSERT INTO dispute_events (
        dispute_id, actor_admin_id, from_assigned_admin_id, to_assigned_admin_id,
        event_type, from_status, to_status, resolution_notes, note, created_at
    ) VALUES (
        NEW.id, v_actor, OLD.assigned_admin_id, NEW.assigned_admin_id,
        v_event_type, OLD.status, NEW.status, NEW.resolution_notes, v_note, clock_timestamp()
    );

    RETURN NULL;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::statement('ALTER TABLE dispute_events DROP CONSTRAINT dispute_events_actor_check');
        DB::statement('ALTER TABLE disputes DROP CONSTRAINT disputes_opened_by_check');
        Schema::table('dispute_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('actor_user_id');
        });
        DB::statement('ALTER TABLE dispute_events ALTER COLUMN actor_admin_id SET NOT NULL');
        Schema::table('disputes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('opened_by_customer_id');
        });
        DB::statement('ALTER TABLE disputes ALTER COLUMN opened_by_admin_id SET NOT NULL');
    }
};
