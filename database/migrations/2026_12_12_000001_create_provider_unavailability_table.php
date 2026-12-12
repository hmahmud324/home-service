<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Provider availability calendar (DECISIONS.md #20): a provider can block a whole day
 * or a single time slot. Blocks only affect NEW assignments; existing orders keep theirs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_unavailability', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
            $table->date('unavailable_on');
            // NULL = the whole day. Otherwise only that slot is blocked.
            $table->foreignId('time_slot_id')->nullable()->constrained('time_slots')->restrictOnDelete();
            $table->string('reason', 120)->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['provider_id', 'unavailable_on']);
        });

        // One live block per provider/date/slot. COALESCE folds the whole-day NULL slot into 0.
        // The partial predicate lets a provider block the same day again after removing it.
        DB::statement('CREATE UNIQUE INDEX provider_unavailability_live_unique ON provider_unavailability (provider_id, unavailable_on, COALESCE(time_slot_id, 0)) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_unavailability');
    }
};
