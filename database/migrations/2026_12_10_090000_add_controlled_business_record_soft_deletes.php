<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'customers',
        'suppliers',
        'fleet_units',
        'trucking_calculations',
        'trading_calculations',
    ];

    private const PERMISSIONS = [
        ['customers.delete', 'Delete Unused Customers', 'customers', 'Menghapus sementara customer tanpa referensi transaksi.'],
        ['customers.restore', 'Restore Customers', 'customers', 'Memulihkan customer yang dihapus sementara.'],
        ['suppliers.delete', 'Delete Unused Suppliers & Vendors', 'suppliers', 'Menghapus sementara Supplier tanpa referensi transaksi.'],
        ['suppliers.restore', 'Restore Suppliers & Vendors', 'suppliers', 'Memulihkan Supplier yang dihapus sementara.'],
        ['fleet_units.delete', 'Delete Unused Fleet Units', 'fleet_units', 'Menghapus sementara unit yang belum memiliki Schedule.'],
        ['fleet_units.restore', 'Restore Fleet Units', 'fleet_units', 'Memulihkan unit armada yang dihapus sementara.'],
        ['trucking_calculations.delete', 'Delete Unused Trucking Calculations', 'trucking_calculations', 'Menghapus sementara kalkulasi trucking yang tidak digunakan transaksi.'],
        ['trucking_calculations.restore', 'Restore Trucking Calculations', 'trucking_calculations', 'Memulihkan kalkulasi trucking yang dihapus sementara.'],
        ['trading_calculations.delete', 'Delete Unused Trading Calculations', 'trading_calculations', 'Menghapus sementara kalkulasi trading yang tidak digunakan transaksi.'],
        ['trading_calculations.restore', 'Restore Trading Calculations', 'trading_calculations', 'Memulihkan kalkulasi trading yang dihapus sementara.'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->softDeletesTz();
            });
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_trucking_calculation_snapshot_mutation()
            RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' OR (to_jsonb(OLD) - 'deleted_at' - 'updated_at') IS DISTINCT FROM (to_jsonb(NEW) - 'deleted_at' - 'updated_at') THEN
                    RAISE EXCEPTION 'Trucking calculation snapshots are immutable; only lifecycle timestamps may change.';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE OR REPLACE FUNCTION prevent_trading_calculation_snapshot_mutation()
            RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' OR (to_jsonb(OLD) - 'deleted_at' - 'updated_at') IS DISTINCT FROM (to_jsonb(NEW) - 'deleted_at' - 'updated_at') THEN
                    RAISE EXCEPTION 'Trading calculation snapshots are immutable; only lifecycle timestamps may change.';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        $now = now();
        DB::table('permissions')->insert(array_map(fn (array $permission): array => [
            'slug' => $permission[0],
            'name' => $permission[1],
            'module' => $permission[2],
            'description' => $permission[3],
            'created_at' => $now,
            'updated_at' => $now,
        ], self::PERMISSIONS));
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('slug', array_column(self::PERMISSIONS, 0))->pluck('id');
        if (DB::table('permission_role')->whereIn('permission_id', $permissionIds)->exists()) {
            throw new RuntimeException('Cannot remove business lifecycle permissions while role grants exist.');
        }

        foreach (self::TABLES as $tableName) {
            if (DB::table($tableName)->whereNotNull('deleted_at')->exists()) {
                throw new RuntimeException("Cannot remove {$tableName}.deleted_at while soft-deleted records exist.");
            }
        }

        DB::table('permissions')->whereIn('id', $permissionIds)->delete();

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_trucking_calculation_snapshot_mutation()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Trucking calculation snapshots cannot be updated or deleted.';
            END;
            $$ LANGUAGE plpgsql;

            CREATE OR REPLACE FUNCTION prevent_trading_calculation_snapshot_mutation()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Trading calculation snapshots cannot be updated or deleted.';
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropSoftDeletesTz();
            });
        }
    }
};
