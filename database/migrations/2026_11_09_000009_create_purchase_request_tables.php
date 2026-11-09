<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_uuid')->unique();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('requester_name_snapshot', 150);
            $table->string('department_name_snapshot', 150);
            $table->string('department_code_snapshot', 50);
            $table->text('description');
            $table->string('status', 20)->default('draft');
            $table->decimal('total_estimated', 25, 2)->default(0);
            $table->timestamps();
            $table->index(['requester_id', 'created_at']);
            $table->index(['department_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('purchase_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 3);
            $table->string('unit', 30);
            $table->decimal('estimated_unit_price', 14, 2);
            $table->decimal('estimated_total', 23, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['purchase_request_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_request_items');
        Schema::dropIfExists('purchase_requests');
    }
};
