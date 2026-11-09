<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_trucking_calculation_snapshot_mutation()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Trucking calculation snapshots cannot be updated or deleted.';
            END;
            $$ LANGUAGE plpgsql;

            DO $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1
                    FROM pg_trigger
                    WHERE tgname = 'trucking_calculations_immutable'
                      AND tgrelid = 'trucking_calculations'::regclass
                      AND NOT tgisinternal
                ) THEN
                    EXECUTE 'CREATE TRIGGER trucking_calculations_immutable
                        BEFORE UPDATE OR DELETE ON trucking_calculations
                        FOR EACH ROW EXECUTE FUNCTION prevent_trucking_calculation_snapshot_mutation()';
                END IF;
            END;
            $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trucking_calculations_immutable ON trucking_calculations;
            DROP FUNCTION IF EXISTS prevent_trucking_calculation_snapshot_mutation();
        SQL);
    }
};
