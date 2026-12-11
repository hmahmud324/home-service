<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 | PostgreSQL functions and triggers (spec section 7).
 |
 |  - order_items change      -> recalculates orders.subtotal, total_amount, platform_commission
 |  - orders discount/rate    -> same recalculation
 |  - orders insert/status    -> appends a row to order_status_logs (actor/reason via app.* settings)
 |  - order_status_logs       -> append-only
 |  - order_items             -> editable only while the parent order is 'pending'
 |
 | Source of truth: order_items (snapshots) + orders.discount_amount + orders.commission_rate_snapshot.
 | Commission baseline (DECISION REQUIRED): rate% x (sum of quantity*unit price - discount), visiting fees excluded.
 | None of these functions COMMIT or ROLLBACK; Laravel owns the transaction.
 | The recalculation UPDATE never lists "status", "discount_amount" or "commission_rate_snapshot",
 | so none of these triggers can fire themselves again.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_recalculate_order_totals(p_order_id bigint) RETURNS void AS $$
BEGIN
    UPDATE orders o
    SET subtotal = s.subtotal,
        total_amount = GREATEST(0, s.subtotal - o.discount_amount),
        platform_commission = ROUND(GREATEST(0, s.service_amount - o.discount_amount) * o.commission_rate_snapshot / 100, 2)
    FROM (
        SELECT COALESCE(SUM(line_subtotal), 0) AS subtotal,
               COALESCE(SUM(quantity * unit_price_snapshot), 0) AS service_amount
        FROM order_items
        WHERE order_id = p_order_id
    ) s
    WHERE o.id = p_order_id;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_order_items_after_change() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        PERFORM hs_recalculate_order_totals(OLD.order_id);
    ELSE
        PERFORM hs_recalculate_order_totals(NEW.order_id);
        IF TG_OP = 'UPDATE' AND OLD.order_id <> NEW.order_id THEN
            PERFORM hs_recalculate_order_totals(OLD.order_id);
        END IF;
    END IF;
    RETURN NULL;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_guard_order_items() RETURNS trigger AS $$
DECLARE
    v_order_id bigint;
    v_status text;
BEGIN
    IF TG_OP = 'DELETE' THEN
        v_order_id := OLD.order_id;
    ELSE
        v_order_id := NEW.order_id;
    END IF;

    SELECT status INTO v_status FROM orders WHERE id = v_order_id;

    IF v_status IS DISTINCT FROM 'pending' THEN
        RAISE EXCEPTION 'Order items can only change while the order is pending (order %, status %).', v_order_id, v_status;
    END IF;

    IF TG_OP = 'DELETE' THEN
        RETURN OLD;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_orders_after_money_change() RETURNS trigger AS $$
BEGIN
    PERFORM hs_recalculate_order_totals(NEW.id);
    RETURN NULL;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_log_order_status() RETURNS trigger AS $$
DECLARE
    v_actor bigint;
    v_reason text;
BEGIN
    v_actor := NULLIF(current_setting('app.current_user_id', true), '')::bigint;
    v_reason := NULLIF(current_setting('app.status_reason', true), '');

    IF TG_OP = 'INSERT' THEN
        INSERT INTO order_status_logs (order_id, old_status, new_status, changed_by_user_id, reason, created_at)
        VALUES (NEW.id, NULL, NEW.status, v_actor, v_reason, clock_timestamp());
    ELSIF NEW.status IS DISTINCT FROM OLD.status THEN
        INSERT INTO order_status_logs (order_id, old_status, new_status, changed_by_user_id, reason, created_at)
        VALUES (NEW.id, OLD.status, NEW.status, v_actor, v_reason, clock_timestamp());
    END IF;

    RETURN NULL;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_block_status_log_changes() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'order_status_logs is append-only';
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared('DROP TRIGGER IF EXISTS trg_order_items_guard ON order_items');
        DB::unprepared('CREATE TRIGGER trg_order_items_guard BEFORE INSERT OR UPDATE OR DELETE ON order_items FOR EACH ROW EXECUTE FUNCTION hs_guard_order_items()');

        DB::unprepared('DROP TRIGGER IF EXISTS trg_order_items_totals ON order_items');
        DB::unprepared('CREATE TRIGGER trg_order_items_totals AFTER INSERT OR UPDATE OR DELETE ON order_items FOR EACH ROW EXECUTE FUNCTION hs_order_items_after_change()');

        DB::unprepared('DROP TRIGGER IF EXISTS trg_orders_money_change ON orders');
        DB::unprepared('CREATE TRIGGER trg_orders_money_change AFTER UPDATE OF discount_amount, commission_rate_snapshot ON orders FOR EACH ROW WHEN (OLD.discount_amount IS DISTINCT FROM NEW.discount_amount OR OLD.commission_rate_snapshot IS DISTINCT FROM NEW.commission_rate_snapshot) EXECUTE FUNCTION hs_orders_after_money_change()');

        DB::unprepared('DROP TRIGGER IF EXISTS trg_orders_status_log_insert ON orders');
        DB::unprepared('CREATE TRIGGER trg_orders_status_log_insert AFTER INSERT ON orders FOR EACH ROW EXECUTE FUNCTION hs_log_order_status()');

        DB::unprepared('DROP TRIGGER IF EXISTS trg_orders_status_log_update ON orders');
        DB::unprepared('CREATE TRIGGER trg_orders_status_log_update AFTER UPDATE OF status ON orders FOR EACH ROW WHEN (OLD.status IS DISTINCT FROM NEW.status) EXECUTE FUNCTION hs_log_order_status()');

        DB::unprepared('DROP TRIGGER IF EXISTS trg_order_status_logs_append_only ON order_status_logs');
        DB::unprepared('CREATE TRIGGER trg_order_status_logs_append_only BEFORE UPDATE OR DELETE ON order_status_logs FOR EACH ROW EXECUTE FUNCTION hs_block_status_log_changes()');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_order_status_logs_append_only ON order_status_logs');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_orders_status_log_update ON orders');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_orders_status_log_insert ON orders');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_orders_money_change ON orders');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_order_items_totals ON order_items');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_order_items_guard ON order_items');

        DB::unprepared('DROP FUNCTION IF EXISTS hs_block_status_log_changes()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_log_order_status()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_orders_after_money_change()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_guard_order_items()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_order_items_after_change()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_recalculate_order_totals(bigint)');
    }
};
