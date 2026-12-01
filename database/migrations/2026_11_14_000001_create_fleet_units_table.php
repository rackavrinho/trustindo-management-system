<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fleet_units', function (Blueprint $table) {
            $table->id();
            $table->string('unit_code', 40)->unique();
            $table->string('license_plate', 20)->unique();
            $table->string('unit_name', 120)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index('created_by');
        });

        // Canonical values are uppercase ASCII. Codes have no whitespace;
        // license plates use one space between tokens. This matches Laravel normalization.
        DB::statement("ALTER TABLE fleet_units ADD CONSTRAINT fleet_units_unit_code_normalized CHECK (unit_code = upper(btrim(unit_code)) AND unit_code ~ '^[A-Z0-9][A-Z0-9._/-]*$')");
        DB::statement("ALTER TABLE fleet_units ADD CONSTRAINT fleet_units_license_plate_normalized CHECK (license_plate = upper(regexp_replace(btrim(license_plate), '[[:space:]]+', ' ', 'g')) AND license_plate ~ '^[A-Z0-9][A-Z0-9 -]*$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_units');
    }
};
