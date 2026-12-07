<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['vendor_quotations.delete', 'Hapus Draft Quotation Vendor', 'purchasing', 'Menghapus Quotation Vendor Draft tanpa Purchase Order.'],
        ['vendor_quotations.restore', 'Pulihkan Quotation Vendor', 'purchasing', 'Memulihkan Quotation Vendor terhapus yang masih valid.'],
        ['vendor_purchase_orders.delete', 'Hapus Draft Vendor PO', 'purchasing', 'Menghapus Vendor PO Draft tanpa penerimaan atau invoice.'],
        ['vendor_purchase_orders.restore', 'Pulihkan Vendor PO', 'purchasing', 'Memulihkan Vendor PO Draft yang masih valid.'],
    ];

    public function up(): void
    {
        foreach (['vendor_quotations', 'vendor_purchase_orders'] as $tableName) {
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
            throw new RuntimeException('Cannot remove purchasing lifecycle permissions while role grants exist.');
        }

        foreach (['vendor_purchase_orders', 'vendor_quotations'] as $tableName) {
            if (DB::table($tableName)->whereNotNull('deleted_at')->exists()) {
                throw new RuntimeException('Cannot remove soft-delete columns while deleted purchasing records exist.');
            }
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
        foreach (['vendor_purchase_orders', 'vendor_quotations'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }
};
