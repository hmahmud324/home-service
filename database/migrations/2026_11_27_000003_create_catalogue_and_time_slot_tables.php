<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->decimal('base_price', 12, 2);
            $table->decimal('visiting_fee', 12, 2)->default(0);
            $table->unsignedInteger('estimated_duration_minutes');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->index('category_id');
            $table->index('is_active');
        });

        DB::statement('ALTER TABLE services ADD CONSTRAINT services_base_price_check CHECK (base_price >= 0)');
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_visiting_fee_check CHECK (visiting_fee >= 0)');
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_duration_check CHECK (estimated_duration_minutes > 0)');

        Schema::create('time_slots', function (Blueprint $table) {
            $table->id();
            $table->string('label', 60);
            $table->time('starts_at');
            $table->time('ends_at');
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE time_slots ADD CONSTRAINT time_slots_range_check CHECK (ends_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('time_slots');
        Schema::dropIfExists('services');
        Schema::dropIfExists('categories');
    }
};
