<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trading_calculations', function (Blueprint $table) {
            $table->id();
            $table->uuid('calculation_uuid')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recalculated_from_id')->nullable()->constrained('trading_calculations')->nullOnDelete();
            $table->string('transaction_name', 200);
            $table->string('status', 32)->default('draft');
            $table->string('currency', 3)->default('IDR');
            $table->jsonb('input_snapshot');
            $table->jsonb('items_snapshot');
            $table->jsonb('costs_snapshot');
            $table->jsonb('result_snapshot');
            $table->decimal('total_capital', 20, 2);
            $table->decimal('markup_percent', 7, 4);
            $table->decimal('markup_amount', 20, 2);
            $table->decimal('selling_price', 20, 2);
            $table->timestamps();
            $table->index(['created_by', 'created_at']);
            $table->index(['customer_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trading_calculations');
    }
};
