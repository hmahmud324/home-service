<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fail fast: this project relies on PostgreSQL features (triggers, partial indexes, jsonb).
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Home Service Marketplace requires PostgreSQL. Set DB_CONNECTION=pgsql (also in phpunit.xml).');
        }

        Schema::table('users', function (Blueprint $table) {
            // Safe default: public registration can only ever produce a customer.
            $table->string('role', 20)->default('customer');
            $table->string('phone', 30)->nullable();
            $table->index('role');
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('customer','provider','admin'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn(['role', 'phone']);
        });
    }
};
