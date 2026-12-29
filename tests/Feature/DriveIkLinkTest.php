<?php

namespace Tests\Feature;

use App\Services\DriveIkLibraryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DriveIkLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
    }

    public function test_drive_ik_matching_links_temuan_and_master_documents_for_direct_print(): void
    {
        $fakeHtml = <<<'HTML'
<div class="flip-entry" id="entry-19jwI8Lo6txAYMMQMCMWx1nwsKdgvNUKC"><a href="https://drive.google.com/file/d/19jwI8Lo6txAYMMQMCMWx1nwsKdgvNUKC/view"><div class="flip-entry-title">PRD-PP-SKF-IK-02-41 IK Penanganan Pipa Sambungan Rev 00.pdf</div><div class="flip-entry-last-modified"><div>2026-12-23</div></div></a></div>
<div class="flip-entry" id="entry-1nJB4YNCN_5GDjSYFdp_3zzDC5qYmaHYA"><a href="https://drive.google.com/file/d/1nJB4YNCN_5GDjSYFdp_3zzDC5qYmaHYA/view"><div class="flip-entry-title">PRD-PP-SKF-IK-02-18  IK Straightening Rev 00.pdf</div><div class="flip-entry-last-modified"><div>2026-12-23</div></div></a></div>
<div class="flip-entry" id="entry-1g90kL2WFnSczTir9V-BGJmZ5-I8AZugf"><a href="https://drive.google.com/file/d/1g90kL2WFnSczTir9V-BGJmZ5-I8AZugf/view"><div class="flip-entry-title">PDT-PP-SKF-IK-02-07  IK Bongkar Pasang Roll Forming dan Sizing REV01.pdf</div><div class="flip-entry-last-modified"><div>2026-12-23</div></div></a></div>
HTML;

        Http::fake([
            'https://drive.google.com/embeddedfolderview*' => Http::response($fakeHtml, 200),
        ]);

        // Seed minimal records
        DB::table('ik_kelompok_units')->insert([
            'kelompok' => 'Tubing Ekspansi',
            'unit_dashboard' => 'Mill 507',
            'mesin_master' => 'Mill 507',
            'sort_order' => 1,
        ]);

        DB::table('ik_master_documents')->insert([
            [
                'kelompok' => 'Tubing Ekspansi',
                'unit_dashboard' => 'Mill 507',
                'mesin' => 'Mill 507',
                'jenis_dokumen' => 'Instruksi Kerja',
                'kategori_utama' => 'Dokumen Kerja',
                'no_dokumen' => 'PRD/PP-SKF/IK/02-41',
                'nama_dokumen' => 'Penanganan Pipa Sambungan (Pengujian Destructive)',
                'rev' => '00',
                'tanggal_dok' => '2026-01-01',
                'pic' => 'Sulistiani',
                'lokasi_dok' => 'Panel Mill 507',
                'keterangan' => '',
            ],
            [
                'kelompok' => 'Tubing Ekspansi',
                'unit_dashboard' => 'Mill 507',
                'mesin' => 'Mill 507',
                'jenis_dokumen' => 'Daily Check Sheet',
                'kategori_utama' => 'Daily Check',
                'no_dokumen' => 'MTC/PM/02.3',
                'nama_dokumen' => 'Check Sheet Pemeliharaan Berkala',
                'rev' => '-',
                'tanggal_dok' => '2026-01-01',
                'pic' => '-',
                'lokasi_dok' => 'Panel Mill 507',
                'keterangan' => '',
            ],
        ]);

        DB::table('ik_audit_records')->insert([
            [
                'row_index' => 1,
                'audit_id' => 'AUD-001',
                'tanggal_audit_raw' => '23/12/2026 16:58:46',
                'audit_month' => '2026-12',
                'area' => 'Tubing Ekspansi',
                'mesin' => 'Mill 507',
                'unit_dashboard' => 'Mill 507',
                'kelompok' => 'Tubing Ekspansi',
                'jenis_dokumen' => 'Instruksi Kerja',
                'kategori_utama' => 'Dokumen Kerja',
                'no_dokumen' => 'PRD/PP-SKF/IK/02-41',
                'nama_dokumen' => 'Penanganan Pipa Sambungan (Pengujian Destructive)',
                'rev_dok' => '-',
                'tanggal_dok' => '',
                'pic' => 'Sulistiani',
                'lokasi_dokumen' => '',
                'status' => 'X',
                'temuan' => 'tunggu konfirmasi pak tinton',
                'evidence_url' => '',
                'evidence_file_id' => '',
                'keterangan' => '',
                'auditor' => 'Alfina',
                'kode' => '',
                'direvisi' => '',
                'urutan_cek' => '',
                'waktu_cek' => '23/12/2026 16:58:46',
            ],
        ]);

        // Verify matching logic directly
        $svc = app(DriveIkLibraryService::class);
        $index = $svc->buildFileIndex(true);

        $exact = $svc->matchDocument('PRD/PP-SKF/IK/02-41', $index);
        $this->assertNotNull($exact);
        $this->assertSame('19jwI8Lo6txAYMMQMCMWx1nwsKdgvNUKC', $exact['id']);

        $crossPrefix = $svc->matchDocument('PRD/PP-SKF/IK/02-07', $index);
        $this->assertNotNull($crossPrefix);
        $this->assertSame('1g90kL2WFnSczTir9V-BGJmZ5-I8AZugf', $crossPrefix['id']);

        $nonIk = $svc->matchDocument('MTC/PM/02.3', $index);
        $this->assertNull($nonIk);

        // Verify /temuan renders Drive IK link & global print engine
        $this->get('/temuan')
            ->assertOk()
            ->assertSee('globalIkPrintFrame')
            ->assertSee('globalIkPreviewModal')
            ->assertSee('Print IK')
            ->assertSee('Siap Print IK')
            ->assertSee('19jwI8Lo6txAYMMQMCMWx1nwsKdgvNUKC')
            ->assertSee('16Uudl6SUY2v_p8WOCOLH3EUe8ZOtiioR');

        // Verify /master renders Drive IK link & Print IK column
        $this->get('/master')
            ->assertOk()
            ->assertSee('Print IK (Drive)')
            ->assertSee('19jwI8Lo6txAYMMQMCMWx1nwsKdgvNUKC')
            ->assertSee('16Uudl6SUY2v_p8WOCOLH3EUe8ZOtiioR');

        // Verify / (overview) renders Print IK on recent findings
        $this->get('/')
            ->assertOk()
            ->assertSee('Print IK')
            ->assertSee('19jwI8Lo6txAYMMQMCMWx1nwsKdgvNUKC');
    }

    public function test_subfolder_scan_copy_of_strip_and_strict_no_dokumen_edit_from_drive_list(): void
    {
        $rootHtml = <<<'HTML'
<div class="flip-entry" id="entry-1Aunx99UbW43TA8kuESPMorM6XTsPSbE2"><a href="https://drive.google.com/drive/folders/1Aunx99UbW43TA8kuESPMorM6XTsPSbE2"><div class="flip-entry-title">PRODUCTION</div></a></div>
<div class="flip-entry" id="entry-1COPY000000000000000000000000001"><a href="https://drive.google.com/file/d/1COPY000000000000000000000000001/view"><div class="flip-entry-title">Copy of PDT-PP-SKF-IK-02-07  IK Bongkar Pasang Roll Forming dan Sizing REV01.pdf</div><div class="flip-entry-last-modified"><div>2026-12-23</div></div></a></div>
HTML;

        $prodSubHtml = <<<'HTML'
<div class="flip-entry" id="entry-1ORIG000000000000000000000000007"><a href="https://drive.google.com/file/d/1ORIG000000000000000000000000007/view"><div class="flip-entry-title">PDT-PP-SKF-IK-02-07  IK Bongkar Pasang Roll Forming dan Sizing REV01.pdf</div><div class="flip-entry-last-modified"><div>2026-12-23</div></div></a></div>
<div class="flip-entry" id="entry-1PROD000000000000000000000000041"><a href="https://drive.google.com/file/d/1PROD000000000000000000000000041/view"><div class="flip-entry-title">PRD-PP-SKF-IK-02-41 IK Penanganan Pipa Sambungan Rev 00.pdf</div><div class="flip-entry-last-modified"><div>2026-12-23</div></div></a></div>
HTML;

        Http::fake([
            'https://drive.google.com/embeddedfolderview?id=16Uudl6SUY2v_p8WOCOLH3EUe8ZOtiioR*' => Http::response($rootHtml, 200),
            'https://drive.google.com/embeddedfolderview?id=1Aunx99UbW43TA8kuESPMorM6XTsPSbE2*' => Http::response($prodSubHtml, 200),
        ]);

        $id = DB::table('ik_audit_records')->insertGetId([
            'row_index' => 5,
            'audit_id' => 'AUD-005',
            'tanggal_audit_raw' => '23/12/2026 16:41:15',
            'audit_month' => '2026-12',
            'area' => 'Tubing Ekspansi',
            'mesin' => 'Mill 507',
            'unit_dashboard' => 'Mill 507',
            'kelompok' => 'Tubing Ekspansi',
            'jenis_dokumen' => 'Daily Check Sheet',
            'kategori_utama' => 'Daily Check',
            'no_dokumen' => 'MTC/PM/23',
            'nama_dokumen' => 'Check Sheet Pemeliharaan Berkala Mesin Eddy Current',
            'rev_dok' => '-',
            'tanggal_dok' => '',
            'pic' => '-',
            'lokasi_dokumen' => '-',
            'status' => 'O',
            'temuan' => 'Tidak ada ttd',
            'evidence_url' => '',
            'evidence_file_id' => '',
            'keterangan' => '',
            'auditor' => 'Alfina',
            'kode' => '',
            'direvisi' => '',
            'urutan_cek' => '',
            'waktu_cek' => '23/12/2026 16:41:15',
        ]);

        // 1. Subfolder file PRD/PP-SKF/IK/02-41 is discovered & original non-Copy PDT/02-07 is preferred
        $svc = app(DriveIkLibraryService::class);
        $index = $svc->buildFileIndex(true);
        $this->assertSame('1ORIG000000000000000000000000007', $svc->matchDocument('PDT/PP-SKF/IK/02-07', $index)['id']);
        $this->assertSame('1PROD000000000000000000000000041', $svc->matchDocument('PRD/PP-SKF/IK/02-41', $index)['id']);
        $this->assertCount(2, $svc->getSelectableIkOptions(false, $index));

        // 2. Edit modal renders editIkPickerBox with Drive IK options
        $this->get('/temuan')
            ->assertOk()
            ->assertSee('editIkPickerBox')
            ->assertSee('1PROD000000000000000000000000041');

        // 3. Updating status without changing non-IK no_dokumen succeeds
        $this->postJson("/temuan/{$id}", [
            'no_dokumen' => 'MTC/PM/23',
            'status' => 'O',
            'temuan' => 'Update temuan',
        ])->assertOk()->assertJsonPath('record.no_dok', 'MTC/PM/23');

        // 4. Attempting to set an arbitrary no_dokumen NOT in Drive IK list is rejected with 422
        $this->postJson("/temuan/{$id}", [
            'no_dokumen' => 'FAKE/IK/99-99',
            'status' => 'O',
            'temuan' => 'Coba nomor bebas',
        ])->assertStatus(422)->assertJsonPath('ok', false);

        // 5. Updating no_dokumen to a valid Drive IK item succeeds, persists to ik_audit_edits, and enables Print IK
        $this->postJson("/temuan/{$id}", [
            'no_dokumen' => 'PRD/PP-SKF/IK/02-41',
            'status' => 'O',
            'temuan' => 'Tautkan ke IK resmi Drive',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('record.no_dok', 'PRD/PP-SKF/IK/02-41')
            ->assertJsonPath('record.has_ik_file', 'yes')
            ->assertJsonPath('record.ik_file.id', '1PROD000000000000000000000000041');

        $this->assertDatabaseHas('ik_audit_records', [
            'id' => $id,
            'no_dokumen' => 'PRD/PP-SKF/IK/02-41',
        ]);
        $this->assertDatabaseHas('ik_audit_edits', [
            'record_key' => 'AUD-005|5',
            'no_dokumen' => 'PRD/PP-SKF/IK/02-41',
        ]);

        // 6. Creating a manual temuan with audit_date (Tanggal, Bulan, Tahun) persists exact date and derived audit_month
        $this->postJson('/temuan', [
            'audit_date' => '2026-04-15',
            'kelompok' => 'Tubing Ekspansi',
            'unit_dashboard' => 'Mill 507',
            'mesin' => 'Mill 507',
            'jenis_dokumen' => 'Instruksi Kerja',
            'no_dokumen' => 'PRD/PP-SKF/IK/02-41',
            'nama_dokumen' => 'Penanganan Pipa Sambungan',
            'status' => 'O',
            'temuan' => 'Tes tanggal penuh',
        ])
            ->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('record.bulan', '2026-04')
            ->assertJsonPath('record.has_ik_file', 'yes');

        $created = DB::table('ik_audit_records')->where('temuan', 'Tes tanggal penuh')->first();
        $this->assertNotNull($created);
        $this->assertStringStartsWith('15/04/2026 ', $created->tanggal_audit_raw);
    }

    public function test_unit_filtered_master_ik_list_with_per_ik_status_and_batch_store(): void
    {
        Http::fake([
            'https://drive.google.com/embeddedfolderview*' => Http::response('', 200),
        ]);

        DB::table('ik_kelompok_units')->insert([
            ['kelompok' => 'Tubing Ekspansi', 'unit_dashboard' => 'Mill 507', 'mesin_master' => 'Mill 507', 'sort_order' => 1],
            ['kelompok' => 'Quality', 'unit_dashboard' => 'Quality', 'mesin_master' => 'Laboratorium', 'sort_order' => 2],
            ['kelompok' => 'Quality', 'unit_dashboard' => 'Quality', 'mesin_master' => 'Hydro 501', 'sort_order' => 3],
        ]);

        DB::table('ik_master_documents')->insert([
            [
                'kelompok' => 'Tubing Ekspansi',
                'unit_dashboard' => 'Mill 507',
                'mesin' => 'Mill 507',
                'jenis_dokumen' => 'Instruksi Kerja',
                'kategori_utama' => 'Dokumen Kerja',
                'no_dokumen' => 'PRD/PP-SKF/IK/02-15',
                'nama_dokumen' => 'Welding',
                'rev' => '1| V',
                'tanggal_dok' => '2026-01-01',
                'pic' => 'Dwi Budi',
                'lokasi_dok' => 'Panel Welding',
                'keterangan' => '',
            ],
            [
                'kelompok' => 'Tubing Ekspansi',
                'unit_dashboard' => 'Mill 507',
                'mesin' => 'Mill 507',
                'jenis_dokumen' => 'Instruksi Kerja',
                'kategori_utama' => 'Dokumen Kerja',
                'no_dokumen' => 'PRD/PP-SKF/IK/02-16',
                'nama_dokumen' => 'Cooling Section',
                'rev' => '0| O',
                'tanggal_dok' => '2026-01-01',
                'pic' => 'Dwi Budi',
                'lokasi_dok' => '-',
                'keterangan' => '',
            ],
            [
                'kelompok' => 'Quality',
                'unit_dashboard' => 'Quality',
                'mesin' => 'Laboratorium',
                'jenis_dokumen' => 'Form / Dok lain-lain',
                'kategori_utama' => 'Dokumen Kerja',
                'no_dokumen' => '-',
                'nama_dokumen' => 'Company Objectives',
                'rev' => '-',
                'tanggal_dok' => '',
                'pic' => 'Annisa Y',
                'lokasi_dok' => '-',
                'keterangan' => '',
            ],
        ]);

        // 1. Verify formOptions parses embedded Master status (| V, | O) and separates Quality sub-machines
        $svc = app(\App\Services\IkDashboardService::class);
        $opts = $svc->getFindingFormOptions();
        $this->assertCount(2, $opts['allUnitsGrouped']['Quality']);
        $m507Docs = array_values(array_filter($opts['masterDocs'], fn ($d) => $d['mesin'] === 'Mill 507'));
        $this->assertCount(2, $m507Docs);
        $this->assertSame('V', $m507Docs[0]['latest_status']);
        $this->assertSame('1', $m507Docs[0]['rev']);
        $this->assertSame('O', $m507Docs[1]['latest_status']);

        // 2. Verify /temuan renders strict unit-filtered Master IK picker with per-IK status buttons and no "Tampilkan Semua IK"
        $this->get('/temuan')
            ->assertOk()
            ->assertSee('addMasterIkListBox')
            ->assertSee('addUnitSelect')
            ->assertSee("setDocStatus(doc, 'O')", false)
            ->assertSee("setDocStatus(doc, 'X')", false)
            ->assertSee("setDocStatus(doc, 'V')", false)
            ->assertDontSee('Tampilkan Semua IK');

        // 3. Verify batch store saves multiple IK statuses for selected unit cleanly
        $this->postJson('/temuan', [
            'audit_date' => '2026-12-29',
            'kelompok' => 'Tubing Ekspansi',
            'unit_dashboard' => 'Mill 507',
            'mesin' => 'Mill 507',
            'auditor' => 'QA Inspector',
            'temuan' => 'IK Cooling buram',
            'items_json' => json_encode([
                [
                    'no_dokumen' => 'PRD/PP-SKF/IK/02-15',
                    'nama_dokumen' => 'Welding',
                    'jenis_dokumen' => 'Instruksi Kerja',
                    'rev_dok' => '1',
                    'status' => 'V',
                    'pic' => 'Dwi Budi',
                    'is_primary' => false,
                ],
                [
                    'no_dokumen' => 'PRD/PP-SKF/IK/02-16',
                    'nama_dokumen' => 'Cooling Section',
                    'jenis_dokumen' => 'Instruksi Kerja',
                    'rev_dok' => '0',
                    'status' => 'O',
                    'pic' => 'Dwi Budi',
                    'is_primary' => true,
                ],
            ]),
        ])
            ->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonCount(2, 'records');

        $this->assertDatabaseHas('ik_audit_records', [
            'unit_dashboard' => 'Mill 507',
            'no_dokumen' => 'PRD/PP-SKF/IK/02-15',
            'status' => 'V',
        ]);
        $this->assertDatabaseHas('ik_audit_records', [
            'unit_dashboard' => 'Mill 507',
            'no_dokumen' => 'PRD/PP-SKF/IK/02-16',
            'status' => 'O',
            'temuan' => 'IK Cooling buram',
        ]);
    }
}
