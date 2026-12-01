<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operational_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('reconciliation_uuid')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'created_at']);
        });

        Schema::create('operational_reconciliation_delivery_note', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('operational_reconciliation_id')->constrained()->restrictOnDelete();
            $table->foreignId('delivery_note_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['operational_reconciliation_id', 'delivery_note_id'], 'op_recon_delivery_pair_unique');
            $table->index('delivery_note_id', 'op_recon_delivery_note_index');
        });
    }

    public function down(): void
    {
        if (DB::table('operational_reconciliation_delivery_note')->exists()
            || DB::table('operational_reconciliations')->exists()) {
            throw new RuntimeException('Cannot roll back while Operational Reconciliation records or references exist.');
        }

        Schema::dropIfExists('operational_reconciliation_delivery_note');
        Schema::dropIfExists('operational_reconciliations');
    }
};
