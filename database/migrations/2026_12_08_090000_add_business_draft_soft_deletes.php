<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['quotations.delete', 'Hapus Draft Quotation', 'sales', 'Menghapus Quotation Draft tanpa dependency.'],
        ['quotations.restore', 'Pulihkan Quotation', 'sales', 'Memulihkan Quotation terhapus yang masih valid.'],
        ['purchase_requests.delete', 'Hapus Draft Purchase Request', 'accounting', 'Menghapus Purchase Request Draft tanpa dependency.'],
        ['purchase_requests.restore', 'Pulihkan Purchase Request', 'accounting', 'Memulihkan Purchase Request Draft yang masih valid.'],
        ['operational_schedules.delete', 'Hapus Draft Schedule', 'operational', 'Menghapus Schedule Draft tanpa Delivery Note.'],
        ['operational_schedules.restore', 'Pulihkan Schedule', 'operational', 'Memulihkan Schedule Draft yang masih valid.'],
    ];

    public function up(): void
    {
        foreach (['quotations', 'purchase_requests', 'operational_schedules'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->softDeletesTz();
            });
        }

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
        $ids = DB::table('permissions')->whereIn('slug', array_column(self::PERMISSIONS, 0))->pluck('id');
        if (DB::table('permission_role')->whereIn('permission_id', $ids)->exists()) {
            throw new RuntimeException('Cannot remove lifecycle permissions while role grants exist.');
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
        foreach (['operational_schedules', 'purchase_requests', 'quotations'] as $tableName) {
            if (DB::table($tableName)->whereNotNull('deleted_at')->exists()) {
                throw new RuntimeException('Cannot remove soft-delete columns while deleted business records exist.');
            }
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }
};
