<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_movement_references', function (Blueprint $table) {
            $table->id();
            $table->uuid('movement_uuid')->unique();
            $table->foreignId('company_bank_account_id')->constrained('company_bank_accounts')->restrictOnDelete();
            $table->string('bank_name_snapshot', 120);
            $table->char('account_number_last4_snapshot', 4);
            $table->char('currency_snapshot', 3);
            $table->date('transaction_date');
            $table->string('direction', 10);
            $table->decimal('amount', 20, 2);
            $table->string('transaction_reference', 150)->nullable();
            $table->text('source_description');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->string('created_by_name_snapshot', 150);
            $table->string('created_department_name_snapshot', 150)->nullable();
            $table->string('created_department_code_snapshot', 50)->nullable();
            $table->string('verification_status', 20)->default('unverified');
            $table->string('matching_status', 20)->default('unmatched');
            $table->timestamps();
            $table->index(['created_by', 'created_at']);
            $table->index(['created_department_id', 'created_at']);
            $table->index(['company_bank_account_id', 'transaction_date']);
            $table->index(['transaction_date', 'direction']);
        });

        DB::statement("ALTER TABLE bank_movement_references ADD CONSTRAINT bank_movement_references_direction_check CHECK (direction IN ('inflow', 'outflow'))");
        DB::statement('ALTER TABLE bank_movement_references ADD CONSTRAINT bank_movement_references_amount_positive_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE bank_movement_references ADD CONSTRAINT bank_movement_references_verification_status_check CHECK (verification_status = 'unverified')");
        DB::statement("ALTER TABLE bank_movement_references ADD CONSTRAINT bank_movement_references_matching_status_check CHECK (matching_status = 'unmatched')");
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_movement_references');
    }
};
