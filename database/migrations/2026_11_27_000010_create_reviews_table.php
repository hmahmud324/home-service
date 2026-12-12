<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('provider_id')->constrained('service_providers')->restrictOnDelete();
            $table->smallInteger('rating');
            $table->text('comment')->nullable();
            $table->timestampsTz();

            $table->index(['provider_id', 'created_at']);
        });

        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_comment_check CHECK (comment IS NULL OR char_length(comment) <= 2000)');

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_recalculate_provider_avg_rating(p_provider_id bigint) RETURNS void AS $$
BEGIN
    PERFORM 1
    FROM service_providers
    WHERE id = p_provider_id
    FOR UPDATE;

    UPDATE service_providers
    SET avg_rating = COALESCE((
            SELECT ROUND(AVG(rating)::numeric, 2)
            FROM reviews
            WHERE provider_id = p_provider_id
        ), 0),
        updated_at = clock_timestamp()
    WHERE id = p_provider_id;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_reviews_after_change() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'UPDATE' AND OLD.provider_id IS DISTINCT FROM NEW.provider_id THEN
        IF OLD.provider_id < NEW.provider_id THEN
            PERFORM hs_recalculate_provider_avg_rating(OLD.provider_id);
            PERFORM hs_recalculate_provider_avg_rating(NEW.provider_id);
        ELSE
            PERFORM hs_recalculate_provider_avg_rating(NEW.provider_id);
            PERFORM hs_recalculate_provider_avg_rating(OLD.provider_id);
        END IF;
    ELSIF TG_OP = 'DELETE' THEN
        PERFORM hs_recalculate_provider_avg_rating(OLD.provider_id);
    ELSE
        PERFORM hs_recalculate_provider_avg_rating(NEW.provider_id);
    END IF;

    RETURN NULL;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared('CREATE TRIGGER trg_reviews_avg_rating AFTER INSERT OR UPDATE OR DELETE ON reviews FOR EACH ROW EXECUTE FUNCTION hs_reviews_after_change()');
    }

    public function down(): void
    {
        if (DB::table('reviews')->exists()) {
            throw new RuntimeException('Cannot roll back the reviews migration while review history exists.');
        }

        DB::unprepared('DROP TRIGGER IF EXISTS trg_reviews_avg_rating ON reviews');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_reviews_after_change()');
        DB::unprepared('DROP FUNCTION IF EXISTS hs_recalculate_provider_avg_rating(bigint)');
        Schema::dropIfExists('reviews');
    }
};
