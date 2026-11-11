<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_profiles', function (Blueprint $table): void {
            $table->string('short_name', 120)->nullable();
            $table->string('whatsapp', 40)->nullable();
            $table->string('document_logo_path')->nullable();
            $table->string('app_tagline', 160)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_profiles', function (Blueprint $table): void {
            $table->dropColumn(['short_name', 'whatsapp', 'document_logo_path', 'app_tagline']);
        });
    }
};
