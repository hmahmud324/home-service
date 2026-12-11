<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_providers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('verification_status', 20)->default('pending');
            // NID is encrypted at rest by the model cast; only the last 4 digits are kept in clear for display.
            $table->text('nid_encrypted')->nullable();
            $table->string('nid_last4', 4)->nullable();
            $table->text('bio')->nullable();
            $table->unsignedSmallInteger('experience_years')->nullable();
            $table->text('verification_notes')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            // Trigger/ledger-maintained caches (Phase 6/7). Never edit these from a form.
            $table->decimal('avg_rating', 3, 2)->default(0);
            $table->decimal('wallet_balance', 12, 2)->default(0);
            $table->timestampsTz();

            $table->index('verification_status');
        });

        DB::statement("ALTER TABLE service_providers ADD CONSTRAINT service_providers_status_check CHECK (verification_status IN ('pending','approved','rejected','suspended'))");
        DB::statement('ALTER TABLE service_providers ADD CONSTRAINT service_providers_rating_check CHECK (avg_rating BETWEEN 0 AND 5)');

        Schema::create('provider_services', function (Blueprint $table) {
            $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->primary(['provider_id', 'service_id']);
            $table->index('service_id');
        });

        Schema::create('provider_areas', function (Blueprint $table) {
            $table->foreignId('provider_id')->constrained('service_providers')->cascadeOnDelete();
            $table->foreignId('service_area_id')->constrained('service_areas')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->primary(['provider_id', 'service_area_id']);
            $table->index('service_area_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_areas');
        Schema::dropIfExists('provider_services');
        Schema::dropIfExists('service_providers');
    }
};
