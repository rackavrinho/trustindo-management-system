<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('purchase_order_uuid')->unique();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('supplier_name_snapshot', 200);
            $table->foreignId('vendor_quotation_id')->nullable()->constrained('vendor_quotations')->restrictOnDelete();
            $table->string('vendor_quotation_reference_snapshot', 120)->nullable();
            $table->date('draft_date');
            $table->char('currency', 3);
            $table->text('notes')->nullable();
            $table->decimal('total_amount', 32, 2);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('creator_name_snapshot', 150);
            $table->string('department_name_snapshot', 150);
            $table->string('department_code_snapshot', 50);
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->index(['created_by', 'created_at']);
            $table->index(['department_id', 'created_at']);
            $table->index(['supplier_id', 'draft_date']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('vendor_purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_purchase_order_id')->constrained('vendor_purchase_orders')->restrictOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 3);
            $table->string('unit', 30);
            $table->decimal('unit_price', 20, 2);
            $table->decimal('line_total', 29, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['vendor_purchase_order_id', 'sort_order']);
        });

        DB::statement("ALTER TABLE vendor_purchase_orders ADD CONSTRAINT vendor_purchase_orders_status_draft_check CHECK (status = 'draft')");
        DB::statement('ALTER TABLE vendor_purchase_orders ADD CONSTRAINT vendor_purchase_orders_total_positive_check CHECK (total_amount > 0)');
        DB::statement('ALTER TABLE vendor_purchase_order_items ADD CONSTRAINT vendor_purchase_order_items_quantity_positive_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE vendor_purchase_order_items ADD CONSTRAINT vendor_purchase_order_items_unit_price_positive_check CHECK (unit_price > 0)');
        DB::statement('ALTER TABLE vendor_purchase_order_items ADD CONSTRAINT vendor_purchase_order_items_line_total_positive_check CHECK (line_total > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_purchase_order_items');
        Schema::dropIfExists('vendor_purchase_orders');
    }
};
