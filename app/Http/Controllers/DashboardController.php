<?php

namespace App\Http\Controllers;

use App\Services\EvidenceUploadService;
use App\Services\IkDashboardService;
use App\Services\IkSyncService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DashboardController extends Controller
{
    public function __construct(
        private readonly IkDashboardService $dashboard,
        private readonly IkSyncService $sync,
        private readonly EvidenceUploadService $uploader,
    ) {}

    public function overview(Request $request)
    {
        $scope = (string) $request->query('scope', 'tubing');
        $month = (string) $request->query('month', 'latest');
        $kategori = (string) $request->query('kategori', 'all');
        $mode = (string) $request->query('mode', 'effective');

        $data = $this->dashboard->getOverviewData($scope, $month, $kategori, $mode);

        return view('dashboard.overview', $data);
    }

    public function mesin(Request $request)
    {
        $scope = (string) $request->query('scope', 'tubing');
        $month = (string) $request->query('month', 'latest');
        $kategori = (string) $request->query('kategori', 'all');
        $mode = (string) $request->query('mode', 'effective');

        $data = $this->dashboard->getMesinDetailData($scope, $month, $kategori, $mode);

        return view('dashboard.mesin', $data);
    }

    public function temuan(Request $request)
    {
        $scope = (string) $request->query('scope', 'tubing');
        $month = (string) $request->query('month', 'all');
        $status = (string) $request->query('status', 'findings');
        $unit = (string) $request->query('unit', '');
        $kategori = (string) $request->query('kategori', 'all');

        $data = $this->dashboard->getAuditRecords($scope, $month, $status, $unit, $kategori);

        return view('dashboard.temuan', $data);
    }

    public function temuanStore(Request $request)
    {
        $validated = $request->validate([
            'audit_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'kelompok' => ['required', 'string', 'max:100'],
            'unit_dashboard' => ['required', 'string', 'max:120'],
            'mesin' => ['nullable', 'string', 'max:120'],
            'jenis_dokumen' => ['nullable', 'string', 'max:120'],
            'no_dokumen' => ['nullable', 'string', 'max:150'],
            'nama_dokumen' => ['required', 'string', 'max:500'],
            'rev_dok' => ['nullable', 'string', 'max:40'],
            'status' => ['required', 'in:V,O,X'],
            'temuan' => ['nullable', 'string', 'max:2000'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'lokasi_dokumen' => ['nullable', 'string', 'max:500'],
            'pic' => ['nullable', 'string', 'max:120'],
            'auditor' => ['nullable', 'string', 'max:120'],
            'evidence_url' => ['nullable', 'string', 'max:1000'],
            'evidence_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:4096'],
        ]);

        if ($request->hasFile('evidence_file')) {
            try {
                $uploaded = $this->uploader->upload($request->file('evidence_file'), $validated['unit_dashboard']);
                $validated['evidence_url'] = $uploaded['url'];
            } catch (Throwable $e) {
                return response()->json(['ok' => false, 'message' => 'Upload foto gagal: '.$e->getMessage()], 422);
            }
        }

        $record = $this->dashboard->createManualAuditRecord($validated);

        return response()->json([
            'ok' => true,
            'message' => 'Temuan baru berhasil ditambahkan & tersimpan permanen di Neon.',
            'record' => $record,
        ], 201);
    }

    public function temuanUpdate(Request $request, int $id)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:V,O,X'],
            'temuan' => ['nullable', 'string', 'max:2000'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'lokasi_dokumen' => ['nullable', 'string', 'max:500'],
            'pic' => ['nullable', 'string', 'max:120'],
            'rev_dok' => ['nullable', 'string', 'max:40'],
            'auditor' => ['nullable', 'string', 'max:120'],
            'evidence_url' => ['nullable', 'string', 'max:1000'],
            'edited_by' => ['nullable', 'string', 'max:120'],
            'evidence_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:4096'],
        ]);

        if ($request->hasFile('evidence_file')) {
            try {
                $uploaded = $this->uploader->upload($request->file('evidence_file'), 'update-'.$id);
                $validated['evidence_url'] = $uploaded['url'];
            } catch (Throwable $e) {
                return response()->json(['ok' => false, 'message' => 'Upload foto gagal: '.$e->getMessage()], 422);
            }
        }

        $updated = $this->dashboard->updateAuditRecord($id, $validated);
        if (! $updated) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Data temuan tidak ditemukan.'], 404);
            }

            return back()->with('error', 'Data temuan tidak ditemukan.');
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Temuan berhasil diperbarui & tersimpan permanen (aman dari sinkronisasi Google Sheets).',
                'record' => $updated,
            ]);
        }

        return back()->with('success', 'Temuan berhasil diperbarui.');
    }

    public function temuanDestroy(Request $request, int $id)
    {
        $ok = $this->dashboard->deleteManualAuditRecord($id);
        if (! $ok) {
            return response()->json(['ok' => false, 'message' => 'Hanya temuan tambahan manual yang dapat dihapus.'], 422);
        }

        return response()->json(['ok' => true, 'message' => 'Temuan manual berhasil dihapus.']);
    }

    public function temuanReset(Request $request, int $id)
    {
        $this->dashboard->resetAuditRecordEdit($id);
        $this->sync->triggerSync(true);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Edit manual dihapus & data dikembalikan sesuai Google Sheets.',
            ]);
        }

        return back()->with('success', 'Edit manual direset & data dikembalikan dari Google Sheets.');
    }

    public function master(Request $request)
    {
        $scope = (string) $request->query('scope', 'tubing');
        $unit = (string) $request->query('unit', '');
        $jenis = (string) $request->query('jenis', '');

        $data = $this->dashboard->getMasterDocuments($scope, $unit, $jenis);

        return view('dashboard.master', $data);
    }

    public function masterExport(Request $request): StreamedResponse
    {
        $scope = (string) $request->query('scope', 'tubing');
        $unit = (string) $request->query('unit', '');
        $jenis = (string) $request->query('jenis', '');
        $data = $this->dashboard->getMasterDocuments($scope, $unit, $jenis);

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Kelompok', 'Unit Dashboard', 'Mesin', 'Jenis Dokumen', 'Kategori', 'No Dokumen', 'Nama Dokumen', 'Rev', 'Tanggal', 'PIC', 'Lokasi', 'Keterangan']);
            foreach ($data['rows'] as $r) {
                fputcsv($out, [
                    $r['kelompok'], $r['unit'], $r['mesin'], $r['jenis'], $r['kategori_utama'],
                    $r['no_dok'], $r['nama_dok'], $r['rev'], $r['tanggal'], $r['pic'], $r['lokasi'], $r['keterangan'],
                ]);
            }
            fclose($out);
        }, 'spindo-master-ik-'.date('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function draft(Request $request)
    {
        $scope = (string) $request->query('scope', 'all');
        $data = $this->dashboard->getDraftsData($scope);

        return view('dashboard.draft', $data);
    }

    public function syncIndex()
    {
        $data = $this->dashboard->getSyncStatusData();

        return view('dashboard.sync', $data);
    }

    public function syncRun(Request $request)
    {
        $force = $request->boolean('force');
        $result = $this->sync->triggerSync($force);

        if ($result['ok']) {
            return back()->with('success', '['.strtoupper($result['engine']).'] '.$result['message']);
        }

        return back()->with('error', $result['message']);
    }
}
