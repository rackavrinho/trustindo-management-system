<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('position_title', 100)->nullable();
        });

        Schema::create('user_department_access', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->timestampsTz();
            $table->primary(['user_id', 'department_id']);
            $table->index(['department_id', 'user_id']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('user_department_access') && DB::table('user_department_access')->exists()) {
            throw new RuntimeException('Cannot roll back Department scopes while user assignments exist.');
        }

        if (Schema::hasColumn('users', 'position_title') && DB::table('users')->whereNotNull('position_title')->exists()) {
            throw new RuntimeException('Cannot roll back position titles while user-only titles exist.');
        }

        Schema::dropIfExists('user_department_access');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('position_title');
        });
    }
};
