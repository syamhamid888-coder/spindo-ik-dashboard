<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ik_kelompok_units')) {
            Schema::create('ik_kelompok_units', function (Blueprint $table) {
                $table->id();
                $table->string('kelompok', 100);
                $table->string('unit_dashboard', 120);
                $table->string('mesin_master', 120);
                $table->boolean('is_tubing')->default(false);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ik_master_documents')) {
            Schema::create('ik_master_documents', function (Blueprint $table) {
                $table->id();
                $table->integer('row_index')->default(0);
                $table->string('area', 100)->default('');
                $table->string('mesin', 120)->default('');
                $table->string('unit_dashboard', 120)->default('');
                $table->string('kelompok', 100)->default('');
                $table->string('jenis_dokumen', 120)->default('');
                $table->string('kategori_utama', 60)->default('Dokumen Kerja');
                $table->string('no_dokumen', 150)->default('');
                $table->text('nama_dokumen');
                $table->string('rev', 40)->default('');
                $table->string('tanggal_dok', 60)->default('');
                $table->string('pic', 120)->default('');
                $table->text('lokasi_dok');
                $table->string('kategori', 120)->default('');
                $table->text('keterangan');
                $table->timestamps();
                $table->index(['kelompok', 'unit_dashboard'], 'idx_ik_master_kelompok');
                $table->index(['kategori_utama', 'jenis_dokumen'], 'idx_ik_master_kategori');
            });
        }

        if (! Schema::hasTable('ik_audit_records')) {
            Schema::create('ik_audit_records', function (Blueprint $table) {
                $table->id();
                $table->integer('row_index')->default(0);
                $table->string('audit_id', 120)->default('');
                $table->string('tanggal_audit_raw', 80)->default('');
                $table->string('audit_month', 10)->default('');
                $table->string('area', 100)->default('');
                $table->string('mesin', 120)->default('');
                $table->string('unit_dashboard', 120)->default('');
                $table->string('kelompok', 100)->default('');
                $table->string('jenis_dokumen', 120)->default('');
                $table->string('kategori_utama', 60)->default('Dokumen Kerja');
                $table->string('no_dokumen', 150)->default('');
                $table->text('nama_dokumen');
                $table->string('rev_dok', 40)->default('');
                $table->string('tanggal_dok', 60)->default('');
                $table->string('pic', 120)->default('');
                $table->text('lokasi_dokumen');
                $table->string('status', 10)->default('');
                $table->text('temuan');
                $table->text('evidence_url');
                $table->string('evidence_file_id', 120)->default('');
                $table->text('keterangan');
                $table->string('auditor', 120)->default('');
                $table->string('kode', 80)->default('');
                $table->string('direvisi', 80)->default('');
                $table->string('urutan_cek', 30)->default('');
                $table->string('waktu_cek', 80)->default('');
                $table->timestamps();
                $table->index(['audit_month', 'kelompok', 'unit_dashboard'], 'idx_ik_audit_month_kel');
                $table->index(['status', 'kategori_utama'], 'idx_ik_audit_status');
            });
        }

        if (! Schema::hasTable('ik_monthly_overrides')) {
            Schema::create('ik_monthly_overrides', function (Blueprint $table) {
                $table->id();
                $table->string('bulan', 10);
                $table->string('kategori', 60);
                $table->string('kelompok', 100);
                $table->string('unit', 120)->default('');
                $table->integer('diaudit')->default(0);
                $table->integer('sesuai_v')->default(0);
                $table->timestamps();
                $table->index(['bulan', 'kategori', 'kelompok'], 'idx_ik_override_bulan');
            });
        }

        if (! Schema::hasTable('ik_audit_drafts')) {
            Schema::create('ik_audit_drafts', function (Blueprint $table) {
                $table->id();
                $table->string('draft_key', 200)->unique();
                $table->string('area', 100)->default('');
                $table->string('mesin', 120)->default('');
                $table->string('unit_dashboard', 120)->default('');
                $table->string('kelompok', 100)->default('');
                $table->string('audit_id', 120)->default('');
                $table->string('updated_at_text', 80)->default('');
                $table->string('auditor', 120)->default('');
                $table->integer('total_items')->default(0);
                $table->integer('count_v')->default(0);
                $table->integer('count_o')->default(0);
                $table->integer('count_x')->default(0);
                $table->jsonb('items_json');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ik_sync_logs')) {
            Schema::create('ik_sync_logs', function (Blueprint $table) {
                $table->id();
                $table->string('spreadsheet_id', 120)->default('');
                $table->string('triggered_by', 40)->default('manual');
                $table->string('source_hash', 128)->default('');
                $table->string('status', 30)->default('success');
                $table->integer('kelompok_count')->default(0);
                $table->integer('master_count')->default(0);
                $table->integer('audit_count')->default(0);
                $table->integer('override_count')->default(0);
                $table->integer('draft_count')->default(0);
                $table->integer('total_rows')->default(0);
                $table->integer('duration_ms')->default(0);
                $table->text('message');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ik_sync_logs');
        Schema::dropIfExists('ik_audit_drafts');
        Schema::dropIfExists('ik_monthly_overrides');
        Schema::dropIfExists('ik_audit_records');
        Schema::dropIfExists('ik_master_documents');
        Schema::dropIfExists('ik_kelompok_units');
    }
};
