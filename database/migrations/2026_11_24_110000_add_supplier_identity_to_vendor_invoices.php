<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_invoices', function (Blueprint $table): void {
            $table->foreignId('supplier_id')->nullable()->after('vendor_name_normalized')->constrained('suppliers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('vendor_invoices')->whereNotNull('supplier_id')->exists()) {
            throw new RuntimeException('Cannot remove Vendor Invoice supplier identity while referenced invoice records exist.');
        }

        Schema::table('vendor_invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('supplier_id');
        });
    }
};
