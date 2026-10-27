<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('address')->nullable();
            foreach (['email', 'phone', 'website', 'tax_id', 'registration_id', 'logo_url'] as $field) {
                $table->string($field)->nullable();
            }
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
        });
        DB::table('company_profiles')->insert(['id' => 1, 'name' => 'PT Trustindo Abadi Makmur', 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->string('type')->unique();
            $table->string('name');
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
        });
        Schema::create('document_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_template_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->json('content');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->unique(['document_template_id', 'version']);
        });
        foreach (['QUOTATION' => 'Quotation', 'PO' => 'Purchase Order', 'INVOICE' => 'Invoice', 'BAST' => 'Berita Acara Serah Terima', 'QMS' => 'Dokumen QMS'] as $type => $name) {
            DB::table('document_templates')->insert(['type' => $type, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::create('work_items', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->string('title');
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->foreignId('assignee_id')->constrained('users')->restrictOnDelete();
            $table->string('status')->default('ACTIVE');
            $table->timestamp('due_at');
            $table->timestamp('completed_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['department_id', 'status']);
            $table->index(['assignee_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_items');
        Schema::dropIfExists('document_template_versions');
        Schema::dropIfExists('document_templates');
        Schema::dropIfExists('company_profiles');
    }
};
