<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_quotations', function (Blueprint $table) {
            $table->id();
            $table->uuid('quotation_uuid')->unique();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('supplier_name_snapshot', 200);
            $table->string('vendor_reference_number', 120)->nullable();
            $table->date('quotation_date');
            $table->char('currency', 3);
            $table->decimal('amount', 20, 2);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('creator_name_snapshot', 150);
            $table->string('department_name_snapshot', 150);
            $table->string('department_code_snapshot', 50);
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->index(['created_by', 'created_at']);
            $table->index(['department_id', 'created_at']);
            $table->index(['supplier_id', 'quotation_date']);
            $table->index(['supplier_name_snapshot', 'vendor_reference_number'], 'vendor_quotations_supplier_reference_idx');
            $table->index(['status', 'created_at']);
        });

        DB::statement("ALTER TABLE vendor_quotations ADD CONSTRAINT vendor_quotations_status_draft_check CHECK (status = 'draft')");
        DB::statement('ALTER TABLE vendor_quotations ADD CONSTRAINT vendor_quotations_amount_positive_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_quotations');
    }
};
