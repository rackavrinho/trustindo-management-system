<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operational_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('schedule_reference', 40)->unique();
            $table->timestampTz('scheduled_at', 3);
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('fleet_unit_id')->constrained('fleet_units')->restrictOnDelete();
            $table->string('driver_name', 160);
            $table->text('route_description');
            $table->string('status', 16)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index('scheduled_at');
            $table->index(['customer_id', 'scheduled_at']);
            $table->index(['fleet_unit_id', 'scheduled_at']);
            $table->index(['created_by', 'created_at']);
        });

        DB::statement("ALTER TABLE operational_schedules ADD CONSTRAINT operational_schedules_status_draft_only CHECK (status = 'draft')");
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_schedules');
    }
};
