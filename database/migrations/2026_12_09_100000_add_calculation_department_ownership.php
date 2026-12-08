<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['trucking_calculations', 'trading_calculations'] as $table) {
            if (! Schema::hasColumn($table, 'department_id')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
                    $blueprint->index(['department_id', 'created_at']);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['trucking_calculations', 'trading_calculations'] as $table) {
            if (Schema::hasColumn($table, 'department_id')) {
                $hasOwnership = DB::table($table)->whereNotNull('department_id')->exists();
                if ($hasOwnership) {
                    throw new RuntimeException("Cannot remove populated {$table}.department_id ownership.");
                }
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->dropForeign(['department_id']);
                    $blueprint->dropIndex(['department_id', 'created_at']);
                    $blueprint->dropColumn('department_id');
                });
            }
        }
    }
};
