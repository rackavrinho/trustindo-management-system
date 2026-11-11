<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX vendor_purchase_order_items_id_po_unique ON vendor_purchase_order_items (id, vendor_purchase_order_id)');

        Schema::create('vendor_goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->uuid('receipt_uuid')->unique();
            $table->foreignId('vendor_purchase_order_id')->constrained('vendor_purchase_orders')->restrictOnDelete();
            $table->string('purchase_order_uuid_snapshot', 36);
            $table->string('supplier_name_snapshot', 200);
            $table->date('recorded_date');
            $table->string('source_reference', 200)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('creator_name_snapshot', 150);
            $table->string('department_name_snapshot', 150);
            $table->string('department_code_snapshot', 50);
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->unique(['id', 'vendor_purchase_order_id'], 'vendor_goods_receipts_id_po_unique');
            $table->index(['created_by', 'created_at']);
            $table->index(['vendor_purchase_order_id', 'recorded_date']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('vendor_goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_goods_receipt_id');
            $table->unsignedBigInteger('vendor_purchase_order_id');
            $table->unsignedBigInteger('vendor_purchase_order_item_id');
            $table->string('description_snapshot', 255);
            $table->string('unit_snapshot', 30);
            $table->decimal('quantity', 12, 3);
            $table->timestamps();
            $table->foreign(['vendor_goods_receipt_id', 'vendor_purchase_order_id'], 'vendor_receipt_items_receipt_po_fk')
                ->references(['id', 'vendor_purchase_order_id'])->on('vendor_goods_receipts')->restrictOnDelete();
            $table->foreign(['vendor_purchase_order_item_id', 'vendor_purchase_order_id'], 'vendor_receipt_items_po_item_fk')
                ->references(['id', 'vendor_purchase_order_id'])->on('vendor_purchase_order_items')->restrictOnDelete();
            $table->unique(['vendor_goods_receipt_id', 'vendor_purchase_order_item_id'], 'vendor_receipt_items_unique_po_item');
            $table->index(['vendor_purchase_order_id', 'vendor_purchase_order_item_id'], 'vendor_receipt_items_po_idx');
        });

        DB::statement("ALTER TABLE vendor_goods_receipts ADD CONSTRAINT vendor_goods_receipts_status_draft_check CHECK (status = 'draft')");
        DB::statement('ALTER TABLE vendor_goods_receipt_items ADD CONSTRAINT vendor_goods_receipt_items_quantity_positive_check CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_goods_receipt_items');
        Schema::dropIfExists('vendor_goods_receipts');
        DB::statement('DROP INDEX IF EXISTS vendor_purchase_order_items_id_po_unique');
    }
};
