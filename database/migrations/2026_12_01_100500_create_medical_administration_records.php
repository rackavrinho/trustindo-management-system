<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_administration_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('submission_token')->unique();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('scheduled_date');
            $table->date('completed_date')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['employee_id', 'scheduled_date']);
            $table->index(['scheduled_date', 'employee_id']);
        });

        DB::statement('ALTER TABLE medical_administration_records ADD CONSTRAINT medical_record_date_order_check CHECK (completed_date IS NULL OR completed_date >= scheduled_date)');
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_administration_records');
    }
};
