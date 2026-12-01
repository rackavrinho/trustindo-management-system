<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_notes', function (Blueprint $table): void {
            $table->foreignId('operational_schedule_id')
                ->nullable()
                ->after('customer_purchase_order_id')
                ->constrained('operational_schedules')
                ->restrictOnDelete();
            $table->index('operational_schedule_id', 'delivery_notes_operational_schedule_index');
        });

        DB::statement('ALTER TABLE delivery_notes ALTER COLUMN customer_purchase_order_id DROP NOT NULL');
        DB::statement('ALTER TABLE delivery_notes ALTER COLUMN po_snapshot DROP NOT NULL');
        DB::statement('ALTER TABLE delivery_notes ADD CONSTRAINT delivery_notes_exactly_one_source CHECK ((customer_purchase_order_id IS NOT NULL) <> (operational_schedule_id IS NOT NULL))');
        DB::statement('ALTER TABLE delivery_notes ADD CONSTRAINT delivery_notes_po_snapshot_matches_source CHECK ((customer_purchase_order_id IS NOT NULL AND po_snapshot IS NOT NULL) OR (customer_purchase_order_id IS NULL AND operational_schedule_id IS NOT NULL AND po_snapshot IS NULL))');
    }

    public function down(): void
    {
        if (DB::table('delivery_notes')->whereNotNull('operational_schedule_id')->exists()) {
            throw new RuntimeException('Cannot roll back while Operational Schedule delivery notes exist.');
        }

        DB::statement('ALTER TABLE delivery_notes DROP CONSTRAINT delivery_notes_exactly_one_source');
        DB::statement('ALTER TABLE delivery_notes DROP CONSTRAINT delivery_notes_po_snapshot_matches_source');
        DB::statement('ALTER TABLE delivery_notes ALTER COLUMN customer_purchase_order_id SET NOT NULL');
        DB::statement('ALTER TABLE delivery_notes ALTER COLUMN po_snapshot SET NOT NULL');

        Schema::table('delivery_notes', function (Blueprint $table): void {
            $table->dropForeign(['operational_schedule_id']);
            $table->dropIndex('delivery_notes_operational_schedule_index');
            $table->dropColumn('operational_schedule_id');
        });
    }
};
