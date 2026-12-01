<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operational_schedules', function (Blueprint $table): void {
            $table->foreignId('quotation_id')->nullable()->after('customer_id')->constrained('quotations')->restrictOnDelete();
            $table->index('quotation_id', 'operational_schedules_quotation_index');
        });
    }

    public function down(): void
    {
        if (DB::table('operational_schedules')->whereNotNull('quotation_id')->exists()) {
            throw new RuntimeException('Cannot roll back while Operational Schedules reference Quotations.');
        }

        Schema::table('operational_schedules', function (Blueprint $table): void {
            $table->dropForeign(['quotation_id']);
            $table->dropIndex('operational_schedules_quotation_index');
            $table->dropColumn('quotation_id');
        });
    }
};
