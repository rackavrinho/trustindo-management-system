<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trucking_calculations', function (Blueprint $table) {
            $table->id();
            $table->uuid('calculation_uuid')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recalculated_from_id')->nullable()->constrained('trucking_calculations')->nullOnDelete();
            $table->string('status', 30)->default('calculated');
            $table->string('currency', 3)->default('IDR');
            $table->string('vehicle_unit', 80);
            $table->jsonb('input_snapshot');
            $table->jsonb('cost_breakdown_snapshot');
            $table->jsonb('result_snapshot');
            $table->decimal('total_capital', 20, 2);
            $table->decimal('markup_percent', 7, 4);
            $table->decimal('markup_amount', 20, 2);
            $table->decimal('selling_price', 20, 2);
            $table->timestamps();
            $table->index(['created_by', 'created_at']);
            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trucking_calculations');
    }
};
