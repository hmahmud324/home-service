<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('opened_by_admin_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_admin_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by_admin_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('category', 80);
            $table->text('description');
            $table->string('status', 30)->default('open');
            $table->text('resolution_notes')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
            $table->index(['order_id', 'created_at']);
        });

        DB::statement("ALTER TABLE disputes ADD CONSTRAINT disputes_status_check CHECK (status IN ('open','under_review','resolved','rejected'))");
        DB::statement('ALTER TABLE disputes ADD CONSTRAINT disputes_category_check CHECK (char_length(btrim(category)) BETWEEN 1 AND 80)');
        DB::statement('ALTER TABLE disputes ADD CONSTRAINT disputes_description_check CHECK (char_length(btrim(description)) BETWEEN 1 AND 5000)');
        DB::statement('ALTER TABLE disputes ADD CONSTRAINT disputes_resolution_notes_check CHECK (resolution_notes IS NULL OR char_length(resolution_notes) <= 5000)');
        DB::statement("ALTER TABLE disputes ADD CONSTRAINT disputes_closure_check CHECK ((status IN ('resolved','rejected') AND closed_by_admin_id IS NOT NULL AND closed_at IS NOT NULL) OR (status IN ('open','under_review') AND closed_by_admin_id IS NULL AND closed_at IS NULL))");

        Schema::create('dispute_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained('disputes')->restrictOnDelete();
            $table->foreignId('actor_admin_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('from_assigned_admin_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('to_assigned_admin_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('event_type', 30);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('resolution_notes')->nullable();
            $table->text('note')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['dispute_id', 'created_at']);
        });

        DB::statement("ALTER TABLE dispute_events ADD CONSTRAINT dispute_events_type_check CHECK (event_type IN ('opened','status_changed','assigned','resolution_updated','updated'))");
        DB::statement("ALTER TABLE dispute_events ADD CONSTRAINT dispute_events_from_status_check CHECK (from_status IS NULL OR from_status IN ('open','under_review','resolved','rejected'))");
        DB::statement("ALTER TABLE dispute_events ADD CONSTRAINT dispute_events_to_status_check CHECK (to_status IN ('open','under_review','resolved','rejected'))");
        DB::statement('ALTER TABLE dispute_events ADD CONSTRAINT dispute_events_resolution_notes_check CHECK (resolution_notes IS NULL OR char_length(resolution_notes) <= 5000)');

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

        v_event_type := 'opened';
        INSERT INTO dispute_events (
            dispute_id, actor_admin_id, from_assigned_admin_id, to_assigned_admin_id,
            event_type, from_status, to_status, resolution_notes, note, created_at
        ) VALUES (
            NEW.id, v_actor, NULL, NEW.assigned_admin_id,
            v_event_type, NULL, NEW.status, NEW.resolution_notes, v_note, clock_timestamp()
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

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_block_dispute_history_changes() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'dispute_events is append-only';
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_block_dispute_deletion() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'disputes cannot be deleted';
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared('CREATE TRIGGER trg_disputes_audit AFTER INSERT OR UPDATE ON disputes FOR EACH ROW EXECUTE FUNCTION hs_log_dispute_change()');
        DB::unprepared('CREATE TRIGGER trg_dispute_events_append_only BEFORE UPDATE OR DELETE ON dispute_events FOR EACH ROW EXECUTE FUNCTION hs_block_dispute_history_changes()');
        DB::unprepared('CREATE TRIGGER trg_disputes_no_delete BEFORE DELETE ON disputes FOR EACH ROW EXECUTE FUNCTION hs_block_dispute_deletion()');
    }

    public function down(): void
    {
        if (DB::table('disputes')->exists()) {
            throw new RuntimeException('Cannot roll back the disputes migration while dispute history exists.');
        }

        DB::unprepared('DROP TRIGGER IF EXISTS trg_disputes_no_delete ON disputes');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_dispute_events_append_only ON dispute_events');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_disputes_audit ON disputes');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_block_dispute_deletion()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_block_dispute_history_changes()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_log_dispute_change()');
        Schema::dropIfExists('dispute_events');
        Schema::dropIfExists('disputes');
    }
};
