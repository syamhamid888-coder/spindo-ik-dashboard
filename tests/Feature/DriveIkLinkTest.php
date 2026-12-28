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

    public function test_drive_ik_scans_subfolders_strips_copy_prefix_and_prevents_dept_collision(): void
    {
        $rootHtml = <<<'HTML'
<div class="flip-entry" id="entry-FOLDER_PROD"><a href="https://drive.google.com/drive/folders/FOLDER_PROD"><div class="flip-entry-title">PRODUCTION</div></a></div>
<div class="flip-entry" id="entry-FOLDER_MTC"><a href="https://drive.google.com/drive/folders/FOLDER_MTC"><div class="flip-entry-title">MTC</div></a></div>
<div class="flip-entry" id="entry-FOLDER_WHS"><a href="https://drive.google.com/drive/folders/FOLDER_WHS"><div class="flip-entry-title">WHS</div></a></div>
<div class="flip-entry" id="entry-COPY_02_07"><a href="https://drive.google.com/file/d/COPY_02_07/view"><div class="flip-entry-title">Copy of PDT-PP-SKF-IK-02-07  IK Bongkar Pasang Roll Forming REV01.pdf</div></a></div>
HTML;

        $prodHtml = <<<'HTML'
<div class="flip-entry" id="entry-ORIG_02_07"><a href="https://drive.google.com/file/d/ORIG_02_07/view"><div class="flip-entry-title">PDT-PP-SKF-IK-02-07 IK Bongkar Pasang Roll Forming REV01.pdf</div></a></div>
<div class="flip-entry" id="entry-PROD_02_16"><a href="https://drive.google.com/file/d/PROD_02_16/view"><div class="flip-entry-title">PRD-PP-SKF-IK-02-16  IK Cooling Section Rev 00.pdf</div></a></div>
<div class="flip-entry" id="entry-PROD_02_18"><a href="https://drive.google.com/file/d/PROD_02_18/view"><div class="flip-entry-title">PRD-PP-SKF-IK-02-18  IK Straightening Rev 00.pdf</div></a></div>
HTML;

        $mtcHtml = <<<'HTML'
<div class="flip-entry" id="entry-MTC_01_01"><a href="https://drive.google.com/file/d/MTC_01_01/view"><div class="flip-entry-title">MTC-PM-SKF-IK-01-01 (IK Preventive Coil Car) Rev 02.pdf</div></a></div>
HTML;

        $whsHtml = <<<'HTML'
<div class="flip-entry" id="entry-WHS_01_01"><a href="https://drive.google.com/file/d/WHS_01_01/view"><div class="flip-entry-title">WHS-MM-SKF-IK-01-01 IK Penerimaan Coil dan Strip - Rev 06.pdf</div></a></div>
HTML;

        Http::fake([
            'https://drive.google.com/embeddedfolderview?id=16Uudl6SUY2v_p8WOCOLH3EUe8ZOtiioR*' => Http::response($rootHtml, 200),
            'https://drive.google.com/embeddedfolderview?id=FOLDER_PROD*' => Http::response($prodHtml, 200),
            'https://drive.google.com/embeddedfolderview?id=FOLDER_MTC*' => Http::response($mtcHtml, 200),
            'https://drive.google.com/embeddedfolderview?id=FOLDER_WHS*' => Http::response($whsHtml, 200),
        ]);

        $svc = app(DriveIkLibraryService::class);
        $idx = $svc->buildFileIndex(true);

        // 1. Subfolder files discovered cleanly
        $this->assertSame(6, $idx['total']);
        $m16 = $svc->matchDocument('PRD/PP-SKF/IK/02-16', $idx);
        $this->assertNotNull($m16);
        $this->assertSame('PROD_02_16', $m16['id']);
        $this->assertSame('PRODUCTION', $m16['folder_name']);

        $m18 = $svc->matchDocument('PRD/PP-SKF/IK/02-18', $idx);
        $this->assertNotNull($m18);
        $this->assertSame('PROD_02_18', $m18['id']);

        // 2. Original non-"Copy of" preferred over root "Copy of" duplicate
        $m07 = $svc->matchDocument('PDT/PP-SKF/IK/02-07', $idx);
        $this->assertNotNull($m07);
        $this->assertSame('ORIG_02_07', $m07['id']);

        // 3. Cross-department IK-01-01 stays strictly scoped by department (no MTC <-> WHS collision)
        $mMtc = $svc->matchDocument('MTC/PM-SKF/IK/01-01', $idx);
        $mWhs = $svc->matchDocument('WHS/MM-SKF/IK/01-01', $idx);
        $mUnknown = $svc->matchDocument('ENG/PP-SKF/IK/01-01', $idx);
        $this->assertSame('MTC_01_01', $mMtc['id'] ?? null);
        $this->assertSame('WHS_01_01', $mWhs['id'] ?? null);
        $this->assertNull($mUnknown);
    }
}
