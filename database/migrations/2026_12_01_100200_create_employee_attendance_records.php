<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('submission_token')->unique();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('attendance_date');
            $table->timestampTz('check_in_at')->nullable();
            $table->timestampTz('check_out_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['employee_id', 'attendance_date']);
            $table->index(['attendance_date', 'employee_id']);
        });

        DB::statement('ALTER TABLE employee_attendance_records ADD CONSTRAINT employee_attendance_time_order_check CHECK (check_in_at IS NULL OR check_out_at IS NULL OR check_out_at > check_in_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_attendance_records');
    }
};
