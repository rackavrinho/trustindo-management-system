<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_assets', function (Blueprint $table): void {
            $table->id();
            $table->uuid('submission_token')->unique();
            $table->string('asset_number', 50)->unique();
            $table->string('name', 160);
            $table->string('asset_type', 100);
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->foreignId('custodian_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->string('location', 160)->nullable();
            $table->string('status', 16)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['department_id', 'status', 'name']);
            $table->index(['asset_type', 'status']);
            $table->index(['custodian_employee_id', 'status']);
        });

        DB::statement("ALTER TABLE company_assets ADD CONSTRAINT company_assets_asset_number_normalized CHECK (asset_number = upper(btrim(asset_number)) AND asset_number ~ '^[A-Z0-9][A-Z0-9._/-]*$')");
        DB::statement("ALTER TABLE company_assets ADD CONSTRAINT company_assets_status_check CHECK (status IN ('active', 'inactive'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('company_assets');
    }
};
