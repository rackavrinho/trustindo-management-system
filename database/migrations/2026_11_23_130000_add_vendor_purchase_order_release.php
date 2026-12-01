<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_purchase_orders', function (Blueprint $table): void {
            $table->timestampTz('released_at', 3)->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE vendor_purchase_orders DROP CONSTRAINT vendor_purchase_orders_status_draft_check');
        DB::statement("ALTER TABLE vendor_purchase_orders ADD CONSTRAINT vendor_purchase_orders_status_allowed_check CHECK (status IN ('draft', 'released'))");
        DB::statement("ALTER TABLE vendor_purchase_orders ADD CONSTRAINT vendor_purchase_orders_release_metadata_check CHECK ((status = 'draft' AND released_at IS NULL AND released_by IS NULL) OR (status = 'released' AND released_at IS NOT NULL AND released_by IS NOT NULL))");
    }

    public function down(): void
    {
        if (DB::table('vendor_purchase_orders')->where('status', 'released')->exists()) {
            throw new RuntimeException('Cannot roll back Vendor PO release while released records exist.');
        }

        DB::statement('ALTER TABLE vendor_purchase_orders DROP CONSTRAINT vendor_purchase_orders_release_metadata_check');
        DB::statement('ALTER TABLE vendor_purchase_orders DROP CONSTRAINT vendor_purchase_orders_status_allowed_check');
        Schema::table('vendor_purchase_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('released_by');
            $table->dropColumn('released_at');
        });
        DB::statement("ALTER TABLE vendor_purchase_orders ADD CONSTRAINT vendor_purchase_orders_status_draft_check CHECK (status = 'draft')");
    }
};
