<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('invoice_uuid')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('draft_date');
            $table->string('currency', 3);
            $table->decimal('total_amount', 20, 2);
            $table->string('status', 24)->default('draft');
            $table->jsonb('customer_snapshot');
            $table->jsonb('billing_snapshot');
            $table->jsonb('invoice_snapshot');
            $table->timestamps();
            $table->index(['customer_id', 'created_at']);
            $table->index(['created_by', 'created_at']);
            $table->index(['status', 'draft_date']);
        });

        Schema::create('customer_invoice_purchase_order', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_invoice_id')->constrained('customer_invoices')->cascadeOnDelete();
            $table->foreignId('customer_purchase_order_id')->constrained('customer_purchase_orders')->restrictOnDelete();
            $table->jsonb('purchase_order_snapshot');
            $table->timestamps();
            $table->unique(['customer_invoice_id', 'customer_purchase_order_id'], 'customer_invoice_po_unique');
            $table->index('customer_purchase_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_invoice_purchase_order');
        Schema::dropIfExists('customer_invoices');
    }
};
