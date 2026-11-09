<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->uuid('quotation_uuid')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('trucking_calculation_id')->nullable()->constrained('trucking_calculations')->restrictOnDelete();
            $table->foreignId('trading_calculation_id')->nullable()->constrained('trading_calculations')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Reserved nullable link for the future Customer PO module; no PO table exists yet.
            $table->unsignedBigInteger('customer_purchase_order_id')->nullable();
            $table->string('status', 24)->default('draft');
            $table->string('currency', 3)->default('IDR');
            $table->string('title', 200)->nullable();
            $table->jsonb('customer_snapshot');
            $table->jsonb('source_snapshot');
            $table->jsonb('price_snapshot');
            $table->decimal('total_amount', 20, 2);
            $table->timestamps();
            $table->index(['created_by', 'created_at']);
            $table->index(['customer_id', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index('customer_purchase_order_id');
        });

        DB::statement('ALTER TABLE quotations ADD CONSTRAINT quotations_exactly_one_source CHECK ((trucking_calculation_id IS NOT NULL) <> (trading_calculation_id IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
