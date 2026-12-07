<?php

use App\Services\PositionNameNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestampTz('must_change_password_at')->nullable();
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_version')->default(1);
        });

        Schema::table('positions', function (Blueprint $table): void {
            $table->string('normalized_name', 100)->nullable();
        });

        $normalizer = app(PositionNameNormalizer::class);
        $normalizedByDepartment = [];
        foreach (DB::table('positions')->select(['id', 'department_id', 'name'])->orderBy('id')->cursor() as $position) {
            $normalized = $normalizer->normalize((string) $position->name);
            $key = $position->department_id.':'.$normalized;
            if (isset($normalizedByDepartment[$key])) {
                throw new RuntimeException('Cannot add normalized Position uniqueness: duplicate department/name records exist (position IDs '.$normalizedByDepartment[$key].' and '.$position->id.'). Review them before activation.');
            }

            $normalizedByDepartment[$key] = $position->id;
            DB::table('positions')->where('id', $position->id)->update(['normalized_name' => $normalized]);
        }

        Schema::table('positions', function (Blueprint $table): void {
            $table->unique(['department_id', 'normalized_name'], 'positions_department_normalized_name_unique');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE user_module_access DROP CONSTRAINT IF EXISTS user_module_access_module_check');
            DB::statement("ALTER TABLE user_module_access ADD CONSTRAINT user_module_access_module_check CHECK (module IN ('sales', 'purchasing', 'accounting', 'hr_ga', 'qms', 'operational', 'dashboard'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            if (DB::table('user_module_access')->whereIn('module', ['operational', 'dashboard'])->exists()) {
                throw new RuntimeException('Cannot roll back Dashboard/Operational module access while user grants exist. Remove those grants explicitly first.');
            }
            DB::statement('ALTER TABLE user_module_access DROP CONSTRAINT IF EXISTS user_module_access_module_check');
            DB::statement("ALTER TABLE user_module_access ADD CONSTRAINT user_module_access_module_check CHECK (module IN ('sales', 'purchasing', 'accounting', 'hr_ga', 'qms'))");
        }

        Schema::table('positions', function (Blueprint $table): void {
            $table->dropUnique('positions_department_normalized_name_unique');
            $table->dropColumn('normalized_name');
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropColumn('permission_version');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('must_change_password_at');
        });
    }
};
