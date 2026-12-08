<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        ['quotations.assign_historical_department', 'Tetapkan Department Historis Quotation', 'sales', 'Menetapkan Department pada Quotation historis Draft setelah bukti dan sumber divalidasi.'],
    ];

    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table): void {
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->index(['department_id', 'created_at'], 'quotations_department_created_at_index');
        });

        $now = now();
        DB::table('permissions')->insert(array_map(fn (array $permission): array => [
            'slug' => $permission[0],
            'name' => $permission[1],
            'module' => $permission[2],
            'description' => $permission[3],
            'created_at' => $now,
            'updated_at' => $now,
        ], self::PERMISSIONS));
    }

    public function down(): void
    {
        if (DB::table('quotations')->whereNotNull('department_id')->exists()) {
            throw new RuntimeException('Cannot remove Quotation Department ownership while assigned records exist.');
        }

        $ids = DB::table('permissions')->whereIn('slug', array_column(self::PERMISSIONS, 0))->pluck('id');
        if (DB::table('permission_role')->whereIn('permission_id', $ids)->exists()) {
            throw new RuntimeException('Cannot remove historical assignment permission while role grants exist.');
        }
        if (DB::table('audit_logs')->where('action', 'quotation.department_assigned')->exists()) {
            throw new RuntimeException('Cannot remove Quotation Department ownership after audited historical assignments.');
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
        Schema::table('quotations', function (Blueprint $table): void {
            $table->dropIndex('quotations_department_created_at_index');
            $table->dropConstrainedForeignId('department_id');
        });
    }
};
