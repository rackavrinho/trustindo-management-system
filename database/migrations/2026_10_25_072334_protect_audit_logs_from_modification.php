<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Protect audit logs against modification and deletion.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION trustindo_reject_audit_log_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                RAISE EXCEPTION 'audit_logs is append-only: % denied', TG_OP
                    USING ERRCODE = '42501';
            END;
            $$;
        SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER trg_audit_logs_prevent_changes
            BEFORE UPDATE OR DELETE ON audit_logs
            FOR EACH ROW
            EXECUTE FUNCTION trustindo_reject_audit_log_mutation()
        SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER trg_audit_logs_prevent_truncate
            BEFORE TRUNCATE ON audit_logs
            FOR EACH STATEMENT
            EXECUTE FUNCTION trustindo_reject_audit_log_mutation()
        SQL);
    }

    /**
     * Remove audit log protection on migration rollback.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(
            'DROP TRIGGER IF EXISTS trg_audit_logs_prevent_changes ON audit_logs'
        );

        DB::statement(
            'DROP TRIGGER IF EXISTS trg_audit_logs_prevent_truncate ON audit_logs'
        );

        DB::statement(
            'DROP FUNCTION IF EXISTS trustindo_reject_audit_log_mutation()'
        );
    }
};
