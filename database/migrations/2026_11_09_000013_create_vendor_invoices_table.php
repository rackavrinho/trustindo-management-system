<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('invoice_uuid')->unique();
            $table->string('vendor_name', 200);
            $table->string('vendor_name_normalized', 200);
            $table->string('vendor_invoice_number', 120);
            $table->string('vendor_invoice_number_normalized', 120);
            $table->char('duplicate_fingerprint', 64)->unique('vendor_invoices_duplicate_fingerprint_unique');
            $table->date('invoice_date');
            $table->decimal('amount', 20, 2);
            $table->char('currency', 3);
            $table->text('description')->nullable();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('requester_name_snapshot', 150);
            $table->string('department_name_snapshot', 150);
            $table->string('department_code_snapshot', 50);
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->index(['requester_id', 'created_at']);
            $table->index(['department_id', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index(['vendor_name_normalized', 'vendor_invoice_number_normalized'], 'vendor_invoices_vendor_number_idx');
        });

        DB::statement("ALTER TABLE vendor_invoices ADD CONSTRAINT vendor_invoices_status_draft_check CHECK (status = 'draft')");
        DB::statement('ALTER TABLE vendor_invoices ADD CONSTRAINT vendor_invoices_amount_positive_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_invoices');
    }
};
