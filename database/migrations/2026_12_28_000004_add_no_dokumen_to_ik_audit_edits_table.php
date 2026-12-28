<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ik_audit_edits') && ! Schema::hasColumn('ik_audit_edits', 'no_dokumen')) {
            Schema::table('ik_audit_edits', function (Blueprint $table) {
                $table->string('no_dokumen', 150)->nullable()->after('row_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ik_audit_edits') && Schema::hasColumn('ik_audit_edits', 'no_dokumen')) {
            Schema::table('ik_audit_edits', function (Blueprint $table) {
                $table->dropColumn('no_dokumen');
            });
        }
    }
};
