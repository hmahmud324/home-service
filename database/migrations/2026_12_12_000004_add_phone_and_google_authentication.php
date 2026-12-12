<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasDuplicatePhones = DB::table('users')
            ->whereNotNull('phone')
            ->selectRaw("regexp_replace(phone, '[[:space:]-]+', '', 'g') AS normalized_phone")
            ->groupByRaw("regexp_replace(phone, '[[:space:]-]+', '', 'g')")
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicatePhones) {
            throw new RuntimeException('Cannot enable phone sign-in until duplicate user phone numbers are resolved.');
        }

        DB::statement("UPDATE users SET phone = regexp_replace(phone, '[[:space:]-]+', '', 'g') WHERE phone IS NOT NULL");

        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id')->nullable()->unique();
        });

        DB::statement('CREATE UNIQUE INDEX users_phone_unique ON users (phone) WHERE phone IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_phone_unique');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn('google_id');
        });
    }
};
