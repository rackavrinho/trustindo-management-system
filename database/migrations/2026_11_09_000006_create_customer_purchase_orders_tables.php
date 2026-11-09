<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('external_po_number', 120);
            $table->date('po_date');
            $table->timestampTz('received_at');
            $table->string('currency', 3);
            $table->decimal('order_amount', 20, 2);
            $table->string('status', 24)->default('recorded');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('customer_snapshot');
            $table->jsonb('po_snapshot');
            $table->timestamps();
            $table->index(['customer_id', 'created_at']);
            $table->index(['external_po_number', 'customer_id']);
            $table->index(['status', 'received_at']);
        });

        Schema::create('customer_purchase_order_quotation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_purchase_order_id')->constrained('customer_purchase_orders')->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained('quotations')->restrictOnDelete();
            $table->jsonb('quotation_snapshot');
            $table->decimal('amount_difference', 20, 2)->nullable();
            $table->timestamps();
            $table->unique(['customer_purchase_order_id', 'quotation_id'], 'customer_po_quotation_unique');
            $table->index('quotation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_purchase_order_quotation');
        Schema::dropIfExists('customer_purchase_orders');
    }
};
