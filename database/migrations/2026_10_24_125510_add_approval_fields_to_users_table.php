<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('approval_status', 20)
                ->default('pending');

            $table->boolean('is_active')
                ->default(false);

            $table->timestampTz('reviewed_at')
                ->nullable();

            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                ALTER TABLE users
                ADD CONSTRAINT users_approval_status_check
                CHECK (approval_status IN ('pending', 'approved', 'rejected'))
            ");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('
                ALTER TABLE users
                DROP CONSTRAINT users_approval_status_check
            ');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['reviewed_by']);

            $table->dropColumn([
                'approval_status',
                'is_active',
                'reviewed_at',
                'reviewed_by',
            ]);
        });
    }
};
