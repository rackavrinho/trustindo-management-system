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
            // Existing users retain their current role-based authorization.
            $table->boolean('module_access_configured')->default(false);
        });

        Schema::create('user_module_access', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('module', 32);
            $table->primary(['user_id', 'module']);
        });

        DB::statement("ALTER TABLE user_module_access ADD CONSTRAINT user_module_access_module_check CHECK (module IN ('sales', 'purchasing', 'accounting'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('user_module_access');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('module_access_configured');
        });
    }
};
