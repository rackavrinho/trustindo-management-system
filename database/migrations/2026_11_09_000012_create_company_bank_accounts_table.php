<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('account_uuid')->unique();
            $table->string('bank_name', 120);
            $table->string('account_holder', 160);
            $table->text('account_number_encrypted');
            $table->char('account_number_fingerprint', 64)->unique('company_bank_accounts_fingerprint_unique');
            $table->char('account_number_last4', 4);
            $table->char('currency', 3);
            $table->string('status', 10)->default('active');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('created_department_name_snapshot', 150)->nullable();
            $table->string('created_department_code_snapshot', 50)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['bank_name', 'currency']);
        });

        DB::statement("ALTER TABLE company_bank_accounts ADD CONSTRAINT company_bank_accounts_status_check CHECK (status IN ('active', 'inactive'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('company_bank_accounts');
    }
};
