<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_areas', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 30)->unique();
            $table->string('city')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('service_area_id')->constrained('service_areas')->restrictOnDelete();
            $table->string('label', 30)->default('Home');
            $table->string('address_line');
            $table->string('landmark', 120)->nullable();
            $table->string('unit', 60)->nullable();
            $table->text('instructions')->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->string('contact_name', 100)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('customer_id');
            $table->index('service_area_id');
        });

        DB::statement('ALTER TABLE customer_addresses ADD CONSTRAINT customer_addresses_lat_check CHECK (latitude IS NULL OR latitude BETWEEN -90 AND 90)');
        DB::statement('ALTER TABLE customer_addresses ADD CONSTRAINT customer_addresses_lng_check CHECK (longitude IS NULL OR longitude BETWEEN -180 AND 180)');

        // At most one default address per customer (ignoring soft-deleted rows).
        DB::statement('CREATE UNIQUE INDEX customer_addresses_one_default_per_customer ON customer_addresses (customer_id) WHERE is_default AND deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('service_areas');
    }
};
