<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_audits', function (Blueprint $table): void {
            $table->id();
            $table->uuid('submission_token')->unique();
            $table->string('audit_number', 50)->unique();
            $table->string('title', 180);
            $table->string('audit_type', 80);
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('auditor_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->date('scheduled_date');
            $table->text('scope')->nullable();
            $table->string('status', 24)->default('scheduled');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['department_id', 'scheduled_date']);
            $table->index(['status', 'scheduled_date']);
        });

        DB::statement("ALTER TABLE internal_audits ADD CONSTRAINT internal_audits_status_check CHECK (status IN ('scheduled', 'in_progress', 'completed'))");
        DB::statement("ALTER TABLE internal_audits ADD CONSTRAINT internal_audits_number_normalized_check CHECK (audit_number <> '' AND audit_number = upper(btrim(audit_number)))");
    }

    public function down(): void
    {
        if (DB::table('internal_audits')->exists()) {
            throw new RuntimeException('Cannot roll back Internal Audit while records exist. Review a forward-only data migration instead.');
        }

        Schema::dropIfExists('internal_audits');
    }
};
