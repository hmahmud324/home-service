<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_wallet_transactions', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->change();
            $table->string('settlement_method', 30)->nullable();
            $table->string('external_reference', 120)->nullable()->unique();
        });

        DB::statement('ALTER TABLE provider_wallet_transactions DROP CONSTRAINT provider_wallet_transactions_type_check');
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_type_check CHECK (type IN ('commission_due','commission_settlement'))");
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_order_check CHECK ((type = 'commission_due' AND order_id IS NOT NULL) OR (type = 'commission_settlement' AND order_id IS NULL))");
        DB::statement("ALTER TABLE provider_wallet_transactions ADD CONSTRAINT provider_wallet_transactions_settlement_details_check CHECK ((type = 'commission_due' AND settlement_method IS NULL AND external_reference IS NULL) OR (type = 'commission_settlement' AND settlement_method IS NOT NULL AND settlement_method IN ('cash','bank_transfer','mobile_money') AND (settlement_method = 'cash' OR external_reference IS NOT NULL)))");

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_apply_provider_wallet_transaction() RETURNS trigger AS $$
BEGIN
    UPDATE service_providers
    SET wallet_balance = wallet_balance + NEW.amount,
        updated_at = clock_timestamp()
    WHERE id = NEW.provider_id
      AND wallet_balance + NEW.amount >= 0;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'provider commission balance cannot be negative';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
    }

    public function down(): void
    {
        if (DB::table('provider_wallet_transactions')->where('type', 'commission_settlement')->exists()) {
            throw new RuntimeException('Cannot roll back wallet settlement fields while settlement history exists.');
        }

        DB::statement('ALTER TABLE provider_wallet_transactions DROP CONSTRAINT provider_wallet_transactions_settlement_details_check');
        DB::statement('ALTER TABLE provider_wallet_transactions DROP CONSTRAINT provider_wallet_transactions_order_check');
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION hs_apply_provider_wallet_transaction() RETURNS trigger AS $$
BEGIN
    UPDATE service_providers
    SET wallet_balance = wallet_balance + NEW.amount,
        updated_at = clock_timestamp()
    WHERE id = NEW.provider_id;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        Schema::table('provider_wallet_transactions', function (Blueprint $table) {
            $table->dropUnique('provider_wallet_transactions_external_reference_unique');
            $table->dropColumn(['settlement_method', 'external_reference']);
            $table->foreignId('order_id')->nullable(false)->change();
        });
    }
};
