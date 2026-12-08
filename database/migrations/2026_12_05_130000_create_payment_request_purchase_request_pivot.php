<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_request_purchase_request', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_request_id')->constrained('payment_requests')->restrictOnDelete();
            $table->foreignId('purchase_request_id')->constrained('purchase_requests')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['payment_request_id', 'purchase_request_id'], 'payment_request_purchase_request_pair_unique');
            $table->index('purchase_request_id', 'payment_request_purchase_request_reverse_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_request_purchase_request')
            && DB::table('payment_request_purchase_request')->exists()) {
            throw new RuntimeException('Cannot roll back payment request references while the pivot contains data.');
        }

        Schema::dropIfExists('payment_request_purchase_request');
    }
};
