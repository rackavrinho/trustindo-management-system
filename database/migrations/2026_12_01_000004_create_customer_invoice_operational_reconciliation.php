<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_invoice_operational_reconciliation', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('operational_reconciliation_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['customer_invoice_id', 'operational_reconciliation_id'], 'invoice_op_recon_pair_unique');
            $table->index('operational_reconciliation_id', 'invoice_op_recon_recon_index');
        });
    }

    public function down(): void
    {
        if (DB::table('customer_invoice_operational_reconciliation')->exists()) {
            throw new RuntimeException('Cannot roll back while Customer Invoice Reconciliation references exist.');
        }

        Schema::dropIfExists('customer_invoice_operational_reconciliation');
    }
};
