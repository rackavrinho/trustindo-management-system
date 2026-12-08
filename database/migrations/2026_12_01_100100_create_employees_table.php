<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('employee_number', 50)->nullable()->unique();
            $table->string('name', 160);
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->foreignId('position_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('employment_status', 16)->default('active');
            $table->date('join_date')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['department_id', 'employment_status', 'name']);
        });

        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_employment_status_check CHECK (employment_status IN ('active', 'inactive'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
