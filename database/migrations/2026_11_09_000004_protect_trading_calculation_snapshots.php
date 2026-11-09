<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS prevent_trading_calculation_snapshot_mutation();

            CREATE FUNCTION prevent_trading_calculation_snapshot_mutation()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Trading calculation snapshots cannot be updated or deleted.';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER trading_calculations_immutable
            BEFORE UPDATE OR DELETE ON trading_calculations
            FOR EACH ROW EXECUTE FUNCTION prevent_trading_calculation_snapshot_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trading_calculations_immutable ON trading_calculations;
            DROP FUNCTION IF EXISTS prevent_trading_calculation_snapshot_mutation();
        SQL);
    }
};
