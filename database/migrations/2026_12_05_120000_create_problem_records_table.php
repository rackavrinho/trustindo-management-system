<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('problem_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('submission_token')->unique();
            $table->string('problem_number', 50)->unique();
            $table->string('title', 180);
            $table->string('problem_type', 80);
            $table->text('description');
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('responsible_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->date('reported_date');
            $table->date('due_date')->nullable();
            $table->text('follow_up')->nullable();
            $table->string('status', 24)->default('open');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['department_id', 'reported_date']);
            $table->index(['status', 'due_date']);
        });

        DB::statement("ALTER TABLE problem_records ADD CONSTRAINT problem_records_status_check CHECK (status IN ('open', 'in_progress', 'completed'))");
        DB::statement("ALTER TABLE problem_records ADD CONSTRAINT problem_records_number_normalized_check CHECK (problem_number <> '' AND problem_number = upper(btrim(problem_number)))");
        DB::statement('ALTER TABLE problem_records ADD CONSTRAINT problem_records_due_date_check CHECK (due_date IS NULL OR due_date >= reported_date)');
    }

    public function down(): void
    {
        if (DB::table('problem_records')->exists()) {
            throw new RuntimeException('Cannot roll back Problem Records while records exist. Review a forward-only recovery instead.');
        }

        Schema::dropIfExists('problem_records');
    }
};
