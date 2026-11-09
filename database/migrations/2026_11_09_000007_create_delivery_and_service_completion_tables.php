<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_notes', function (Blueprint $table) {
            $table->id();
            $table->uuid('delivery_uuid')->unique();
            $table->foreignId('customer_purchase_order_id')->constrained('customer_purchase_orders')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('delivery_date');
            $table->text('origin_address');
            $table->text('destination_address');
            $table->string('vehicle_details', 160)->nullable();
            $table->string('driver_name', 160)->nullable();
            $table->string('recipient_name', 160)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 24)->default('recorded');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('customer_snapshot');
            $table->jsonb('po_snapshot');
            $table->jsonb('delivery_snapshot');
            $table->timestamps();
            // No unique constraint on PO: this permits multiple records without defining partial-delivery policy.
            $table->index(['customer_purchase_order_id', 'delivery_date']);
            $table->index(['created_by', 'created_at']);
            $table->index(['customer_id', 'created_at']);
        });

        Schema::create('delivery_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_note_id')->constrained()->cascadeOnDelete();
            $table->string('description', 240);
            $table->decimal('quantity', 20, 4);
            $table->string('unit', 40);
            $table->jsonb('item_snapshot');
            $table->timestamps();
            $table->index('delivery_note_id');
        });

        Schema::create('service_completion_records', function (Blueprint $table) {
            $table->id();
            $table->uuid('completion_uuid')->unique();
            $table->foreignId('customer_purchase_order_id')->constrained('customer_purchase_orders')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('completion_date');
            $table->text('service_description');
            $table->text('work_location')->nullable();
            $table->string('recipient_name', 160)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 24)->default('recorded');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('customer_snapshot');
            $table->jsonb('po_snapshot');
            $table->jsonb('service_snapshot');
            $table->timestamps();
            $table->index(['customer_purchase_order_id', 'completion_date']);
            $table->index(['created_by', 'created_at']);
            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_note_items');
        Schema::dropIfExists('service_completion_records');
        Schema::dropIfExists('delivery_notes');
    }
};
