<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_purchase_order_purchase_request', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_purchase_order_id')->constrained('customer_purchase_orders')->restrictOnDelete();
            $table->foreignId('purchase_request_id')->constrained('purchase_requests')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['customer_purchase_order_id', 'purchase_request_id'], 'customer_po_pr_unique');
            $table->index('purchase_request_id', 'customer_po_pr_request_index');
        });

        Schema::create('customer_purchase_order_vendor_purchase_order', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_purchase_order_id')->constrained('customer_purchase_orders')->restrictOnDelete();
            $table->foreignId('vendor_purchase_order_id')->constrained('vendor_purchase_orders')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['customer_purchase_order_id', 'vendor_purchase_order_id'], 'customer_po_vpo_unique');
            $table->index('vendor_purchase_order_id', 'customer_po_vpo_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_purchase_order_vendor_purchase_order');
        Schema::dropIfExists('customer_purchase_order_purchase_request');
    }
};
