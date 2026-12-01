<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_invoice_vendor_purchase_order', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_invoice_id')->constrained('vendor_invoices')->restrictOnDelete();
            $table->foreignId('vendor_purchase_order_id')->constrained('vendor_purchase_orders')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['vendor_invoice_id', 'vendor_purchase_order_id'], 'vendor_invoice_po_pair_unique');
        });
        Schema::create('vendor_invoice_vendor_goods_receipt', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_invoice_id')->constrained('vendor_invoices')->restrictOnDelete();
            $table->foreignId('vendor_goods_receipt_id')->constrained('vendor_goods_receipts')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['vendor_invoice_id', 'vendor_goods_receipt_id'], 'vendor_invoice_receipt_pair_unique');
        });
        Schema::create('payment_request_vendor_invoice', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_request_id')->constrained('payment_requests')->restrictOnDelete();
            $table->foreignId('vendor_invoice_id')->constrained('vendor_invoices')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['payment_request_id', 'vendor_invoice_id'], 'payment_request_invoice_pair_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_request_vendor_invoice');
        Schema::dropIfExists('vendor_invoice_vendor_goods_receipt');
        Schema::dropIfExists('vendor_invoice_vendor_purchase_order');
    }
};
