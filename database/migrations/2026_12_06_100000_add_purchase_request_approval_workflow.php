<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table): void {
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('rejected_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->index(['department_id', 'status', 'submitted_at'], 'purchase_requests_review_scope_index');
        });

        DB::statement('ALTER TABLE purchase_requests DROP CONSTRAINT IF EXISTS purchase_requests_status_draft_check');
        DB::statement("ALTER TABLE purchase_requests ADD CONSTRAINT purchase_requests_status_check CHECK (status IN ('draft', 'submitted', 'approved', 'rejected'))");
        DB::statement(<<<'SQL'
            ALTER TABLE purchase_requests ADD CONSTRAINT purchase_requests_approval_metadata_check CHECK (
                (status = 'draft'
                    AND submitted_at IS NULL AND submitted_by IS NULL
                    AND approved_at IS NULL AND approved_by IS NULL
                    AND rejected_at IS NULL AND rejected_by IS NULL AND rejection_reason IS NULL)
                OR (status = 'submitted'
                    AND submitted_at IS NOT NULL AND submitted_by IS NOT NULL
                    AND approved_at IS NULL AND approved_by IS NULL
                    AND rejected_at IS NULL AND rejected_by IS NULL AND rejection_reason IS NULL)
                OR (status = 'approved'
                    AND submitted_at IS NOT NULL AND submitted_by IS NOT NULL
                    AND approved_at IS NOT NULL AND approved_by IS NOT NULL
                    AND rejected_at IS NULL AND rejected_by IS NULL AND rejection_reason IS NULL)
                OR (status = 'rejected'
                    AND submitted_at IS NOT NULL AND submitted_by IS NOT NULL
                    AND approved_at IS NULL AND approved_by IS NULL
                    AND rejected_at IS NOT NULL AND rejected_by IS NOT NULL
                    AND rejection_reason IS NOT NULL AND length(btrim(rejection_reason)) > 0)
            )
            SQL);
    }

    public function down(): void
    {
        if (DB::table('purchase_requests')->where('status', '<>', 'draft')->exists()) {
            throw new RuntimeException('Cannot roll back Purchase Request approval while non-draft requests exist.');
        }

        DB::statement('ALTER TABLE purchase_requests DROP CONSTRAINT IF EXISTS purchase_requests_approval_metadata_check');
        DB::statement('ALTER TABLE purchase_requests DROP CONSTRAINT IF EXISTS purchase_requests_status_check');
        Schema::table('purchase_requests', function (Blueprint $table): void {
            $table->dropIndex('purchase_requests_review_scope_index');
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn(['submitted_at', 'approved_at', 'rejected_at', 'rejection_reason']);
        });
        DB::statement("ALTER TABLE purchase_requests ADD CONSTRAINT purchase_requests_status_draft_check CHECK (status = 'draft')");
    }
};
