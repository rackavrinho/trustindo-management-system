<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_training_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('submission_token')->unique();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('training_name', 160);
            $table->string('provider', 160)->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['employee_id', 'start_date']);
            $table->index(['start_date', 'employee_id']);
        });

        DB::statement('ALTER TABLE employee_training_records ADD CONSTRAINT employee_training_date_order_check CHECK (end_date IS NULL OR end_date >= start_date)');
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_training_records');
    }
};
