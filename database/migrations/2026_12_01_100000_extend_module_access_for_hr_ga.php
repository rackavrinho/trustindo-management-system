<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE user_module_access DROP CONSTRAINT user_module_access_module_check');
        DB::statement("ALTER TABLE user_module_access ADD CONSTRAINT user_module_access_module_check CHECK (module IN ('sales', 'purchasing', 'accounting', 'hr_ga'))");
    }

    public function down(): void
    {
        if (DB::table('user_module_access')->where('module', 'hr_ga')->exists()) {
            throw new RuntimeException('Cannot roll back HR & GA module access while user grants exist. Remove those grants explicitly first.');
        }

        DB::statement('ALTER TABLE user_module_access DROP CONSTRAINT user_module_access_module_check');
        DB::statement("ALTER TABLE user_module_access ADD CONSTRAINT user_module_access_module_check CHECK (module IN ('sales', 'purchasing', 'accounting'))");
    }
};
