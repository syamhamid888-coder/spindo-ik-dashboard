<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ik_audit_edits')) {
            Schema::create('ik_audit_edits', function (Blueprint $table) {
                $table->id();
                $table->string('record_key', 255)->unique();
                $table->string('audit_id', 120)->default('');
                $table->integer('row_index')->default(0);
                $table->string('status', 10)->default('');
                $table->text('temuan');
                $table->text('keterangan');
                $table->text('lokasi_dokumen');
                $table->string('pic', 120)->default('');
                $table->string('rev_dok', 40)->default('');
                $table->string('auditor', 120)->default('');
                $table->text('evidence_url');
                $table->string('evidence_file_id', 120)->default('');
                $table->string('direvisi', 120)->default('');
                $table->string('edited_by', 120)->default('');
                $table->timestamps();
                $table->index(['audit_id', 'row_index'], 'idx_ik_audit_edits_lookup');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ik_audit_edits');
    }
};
