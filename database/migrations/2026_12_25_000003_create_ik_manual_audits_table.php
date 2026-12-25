<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ik_manual_audits')) {
            Schema::create('ik_manual_audits', function (Blueprint $table) {
                $table->id();
                $table->string('audit_id', 120)->unique();
                $table->string('tanggal_audit_raw', 80)->default('');
                $table->string('audit_month', 10)->default('');
                $table->string('area', 100)->default('');
                $table->string('mesin', 120)->default('');
                $table->string('unit_dashboard', 120)->default('');
                $table->string('kelompok', 100)->default('');
                $table->string('jenis_dokumen', 120)->default('Instruksi Kerja');
                $table->string('kategori_utama', 60)->default('Dokumen Kerja');
                $table->string('no_dokumen', 150)->default('');
                $table->text('nama_dokumen');
                $table->string('rev_dok', 40)->default('');
                $table->string('tanggal_dok', 60)->default('');
                $table->string('pic', 120)->default('');
                $table->text('lokasi_dokumen');
                $table->string('status', 10)->default('O');
                $table->text('temuan');
                $table->text('evidence_url');
                $table->string('evidence_file_id', 120)->default('');
                $table->text('keterangan');
                $table->string('auditor', 120)->default('');
                $table->string('direvisi', 120)->default('');
                $table->timestamps();
                $table->index(['audit_month', 'kelompok', 'unit_dashboard'], 'idx_ik_manual_month_kel');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ik_manual_audits');
    }
};
