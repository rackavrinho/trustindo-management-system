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
            $table->softDeletesTz();
            $table->boolean('restoration_review_required')->default(false);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'deleted_at') && DB::table('users')->whereNotNull('deleted_at')->exists()) {
            throw new RuntimeException('Cannot remove user soft-delete support while deleted accounts exist.');
        }

        if (Schema::hasColumn('users', 'restoration_review_required') && DB::table('users')->where('restoration_review_required', true)->exists()) {
            throw new RuntimeException('Cannot remove restoration review state while restored accounts still require review.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropSoftDeletesTz();
            $table->dropColumn('restoration_review_required');
        });
    }
};
