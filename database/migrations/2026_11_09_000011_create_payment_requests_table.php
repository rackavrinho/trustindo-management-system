<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_uuid')->unique();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('requester_name_snapshot', 150);
            $table->string('department_name_snapshot', 150);
            $table->string('department_code_snapshot', 50);
            $table->string('payment_purpose', 500);
            $table->string('recipient', 200);
            $table->decimal('amount', 20, 2);
            $table->char('currency', 3);
            $table->date('requested_at');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->index(['requester_id', 'created_at']);
            $table->index(['department_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        DB::statement("ALTER TABLE payment_requests ADD CONSTRAINT payment_requests_status_draft_check CHECK (status = 'draft')");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_requests');
    }
};
