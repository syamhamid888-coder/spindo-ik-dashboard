<?php

namespace App\Http\Controllers;

use App\Services\DriveIkLibraryService;
use App\Services\EvidenceUploadService;
use App\Services\IkDashboardService;
use App\Services\IkSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DashboardController extends Controller
{
    public function __construct(
        private readonly IkDashboardService $dashboard,
        private readonly IkSyncService $sync,
        private readonly EvidenceUploadService $uploader,
        private readonly DriveIkLibraryService $driveIk,
    ) {}

    public function overview(Request $request)
    {
        $scope = (string) $request->query('scope', 'tubing');
        $month = (string) $request->query('month', 'latest');
        $kategori = (string) $request->query('kategori', 'all');
        $mode = (string) $request->query('mode', 'effective');

        $data = $this->dashboard->getOverviewData($scope, $month, $kategori, $mode);
        $ikIndex = $this->driveIk->buildFileIndex(false);
        foreach ($data['recentFindings'] ?? [] as $finding) {
            $finding->ik_file = $this->driveIk->matchDocument($finding->no_dokumen ?? '', $ikIndex);
        }
        $data['ikDriveFolderUrl'] = $ikIndex['folder_url'];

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
        $ikIndex = $this->driveIk->buildFileIndex($request->boolean('refresh_ik'));
        $matchedCount = 0;
        foreach ($data['rows'] as &$row) {
            $match = $this->driveIk->matchDocument($row['no_dok'] ?? '', $ikIndex);
            $row['ik_file'] = $match;
            $row['has_ik_file'] = $match ? 'yes' : 'no';
            if ($match) {
                $matchedCount++;
            }
        }
        unset($row);
        $data['ikDriveFolderUrl'] = $ikIndex['folder_url'];
        $data['ikLibraryTotal'] = $ikIndex['total'];
        $data['ikMatchedCount'] = $matchedCount;
        $data['ikDriveOptions'] = $this->driveIk->getSelectableIkOptions(false, $ikIndex);

        return view('dashboard.temuan', $data);
    }

    public function temuanStore(Request $request)
    {
        $hasBatch = trim((string) $request->input('items_json', '')) !== '';
        $validated = $request->validate([
            'audit_date' => ['nullable', 'date_format:Y-m-d', 'required_without:audit_month'],
            'audit_month' => ['nullable', 'regex:/^\d{4}-\d{2}$/', 'required_without:audit_date'],
            'kelompok' => ['required', 'string', 'max:100'],
            'unit_dashboard' => ['required', 'string', 'max:120'],
            'mesin' => ['nullable', 'string', 'max:120'],
            'jenis_dokumen' => ['nullable', 'string', 'max:120'],
            'no_dokumen' => ['nullable', 'string', 'max:150'],
            'nama_dokumen' => [$hasBatch ? 'nullable' : 'required', 'string', 'max:500'],
            'rev_dok' => ['nullable', 'string', 'max:40'],
            'status' => [$hasBatch ? 'nullable' : 'required', 'in:V,O,X'],
            'temuan' => ['nullable', 'string', 'max:2000'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'lokasi_dokumen' => ['nullable', 'string', 'max:500'],
            'pic' => ['nullable', 'string', 'max:120'],
            'auditor' => ['nullable', 'string', 'max:120'],
            'evidence_url' => ['nullable', 'string', 'max:1000'],
            'evidence_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:4096'],
            'evidence_files' => ['nullable', 'array'],
            'evidence_files.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:4096'],
            'items_json' => ['nullable', 'string'],
        ]);

        if ($request->hasFile('evidence_file')) {
            try {
                $uploaded = $this->uploader->upload($request->file('evidence_file'), $validated['unit_dashboard']);
                $validated['evidence_url'] = $uploaded['url'];
            } catch (Throwable $e) {
                return response()->json(['ok' => false, 'message' => 'Upload foto gagal: '.$e->getMessage()], 422);
            }
        }

        $ikIndex = $this->driveIk->buildFileIndex(false);

        if ($hasBatch) {
            $batchItems = json_decode((string) $validated['items_json'], true);
            if (! is_array($batchItems) || empty($batchItems)) {
                return response()->json(['ok' => false, 'message' => 'Daftar IK yang dipilih tidak valid.'], 422);
            }

            $createdRecords = [];
            foreach ($batchItems as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $itemStatus = strtoupper(trim((string) ($item['status'] ?? '')));
                $itemNama = trim((string) ($item['nama_dokumen'] ?? ''));
                if (! in_array($itemStatus, ['V', 'O', 'X'], true) || $itemNama === '') {
                    continue;
                }
                $isPrimary = ! empty($item['is_primary']) || (count($batchItems) === 1 && $idx === 0);

                // Resolve per-IK uploaded photo file (if attached on this IK card)
                $itemEvidenceUrl = trim((string) ($item['evidence_url'] ?? ''));
                $fileKey = (string) ($item['file_key'] ?? $idx);
                if ($request->hasFile("evidence_files.{$fileKey}")) {
                    try {
                        $uploadedItem = $this->uploader->upload(
                            $request->file("evidence_files.{$fileKey}"),
                            $validated['unit_dashboard']
                        );
                        $itemEvidenceUrl = $uploadedItem['url'];
                    } catch (Throwable $e) {
                        return response()->json(['ok' => false, 'message' => "Upload foto untuk {$itemNama} gagal: ".$e->getMessage()], 422);
                    }
                } elseif ($itemEvidenceUrl === '' && $isPrimary) {
                    $itemEvidenceUrl = (string) ($validated['evidence_url'] ?? '');
                }

                $itemPayload = [
                    'audit_date' => $validated['audit_date'] ?? null,
                    'audit_month' => $validated['audit_month'] ?? null,
                    'kelompok' => $validated['kelompok'],
                    'unit_dashboard' => $validated['unit_dashboard'],
                    'mesin' => $validated['mesin'] ?? $validated['unit_dashboard'],
                    'jenis_dokumen' => trim((string) ($item['jenis_dokumen'] ?? 'Instruksi Kerja')) ?: 'Instruksi Kerja',
                    'no_dokumen' => trim((string) ($item['no_dokumen'] ?? '')),
                    'nama_dokumen' => $itemNama,
                    'rev_dok' => trim((string) ($item['rev_dok'] ?? '')),
                    'status' => $itemStatus,
                    'temuan' => trim((string) ($item['temuan'] ?? ($isPrimary ? ($validated['temuan'] ?? '') : ''))),
                    'keterangan' => trim((string) ($item['keterangan'] ?? ($isPrimary ? ($validated['keterangan'] ?? '') : ''))),
                    'lokasi_dokumen' => trim((string) ($item['lokasi_dokumen'] ?? ($isPrimary ? ($validated['lokasi_dokumen'] ?? '') : ''))),
                    'pic' => trim((string) ($item['pic'] ?? ($validated['pic'] ?? ''))),
                    'auditor' => $validated['auditor'] ?? '',
                    'evidence_url' => $itemEvidenceUrl,
                ];
                $rec = $this->dashboard->createManualAuditRecord($itemPayload);
                $match = $this->driveIk->matchDocument($rec['no_dok'] ?? '', $ikIndex);
                $rec['ik_file'] = $match;
                $rec['has_ik_file'] = $match ? 'yes' : 'no';
                $createdRecords[] = $rec;
            }

            if (empty($createdRecords)) {
                return response()->json(['ok' => false, 'message' => 'Pilih minimal satu dokumen IK beserta statusnya (O / X / V).'], 422);
            }

            $cnt = count($createdRecords);

            return response()->json([
                'ok' => true,
                'message' => $cnt === 1
                    ? 'Temuan baru berhasil ditambahkan & tersimpan permanen di Neon.'
                    : "Berhasil menyimpan {$cnt} hasil audit IK untuk {$validated['unit_dashboard']} & tersimpan permanen di Neon.",
                'record' => $createdRecords[0],
                'records' => $createdRecords,
            ], 201);
        }

        $record = $this->dashboard->createManualAuditRecord($validated);
        $match = $this->driveIk->matchDocument($record['no_dok'] ?? '', $ikIndex);
        $record['ik_file'] = $match;
        $record['has_ik_file'] = $match ? 'yes' : 'no';

        return response()->json([
            'ok' => true,
            'message' => 'Temuan baru berhasil ditambahkan & tersimpan permanen di Neon.',
            'record' => $record,
            'records' => [$record],
        ], 201);
    }

    public function temuanUpdate(Request $request, int $id)
    {
        $validated = $request->validate([
            'no_dokumen' => ['nullable', 'string', 'max:150'],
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

        $existing = $this->dashboard->findAuditRecordRaw($id);
        if (! $existing) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Data temuan tidak ditemukan.'], 404);
            }

            return back()->with('error', 'Data temuan tidak ditemukan.');
        }

        // Strict validation: Nomor Dokumen IK can ONLY be changed to an official item listed in the Google Drive IK folder
        $submittedNoDok = trim((string) ($validated['no_dokumen'] ?? ''));
        $currentNoDok = trim((string) ($existing->no_dokumen ?? ''));
        $submittedNorm = $this->driveIk->normalizeCode($submittedNoDok);
        $currentNorm = $this->driveIk->normalizeCode($currentNoDok);

        if ($submittedNoDok === '' || $submittedNoDok === '—' || $submittedNorm === $currentNorm) {
            unset($validated['no_dokumen']);
        } else {
            $allowedIk = $this->driveIk->findAllowedOptionByNoDok($submittedNoDok);
            if (! $allowedIk) {
                $errMsg = 'Nomor Dokumen IK hanya dapat diubah sesuai daftar resmi pada folder Google Drive IK.';
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'message' => $errMsg], 422);
                }

                return back()->with('error', $errMsg);
            }
            $validated['no_dokumen'] = $allowedIk['no_dok'];
        }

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

        $match = $this->driveIk->matchDocument($updated['no_dok'] ?? '');
        $updated['ik_file'] = $match;
        $updated['has_ik_file'] = $match ? 'yes' : 'no';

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
        $ikIndex = $this->driveIk->buildFileIndex($request->boolean('refresh_ik'));
        $matchedCount = 0;
        foreach ($data['rows'] as &$row) {
            $match = $this->driveIk->matchDocument($row['no_dok'] ?? '', $ikIndex);
            $row['ik_file'] = $match;
            $row['has_ik_file'] = $match ? 'yes' : 'no';
            if ($match) {
                $matchedCount++;
            }
        }
        unset($row);
        $data['ikDriveFolderUrl'] = $ikIndex['folder_url'];
        $data['ikLibraryTotal'] = $ikIndex['total'];
        $data['ikMatchedCount'] = $matchedCount;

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

    public function printIk(Request $request)
    {
        $refresh = $request->boolean('refresh');
        $library = $this->driveIk->listIkFiles($refresh);

        $kelompokSet = [];
        $unitSet = [];
        $prefixSet = [];
        foreach ($library['files'] as $f) {
            foreach ($f['kelompoks'] as $k) {
                $kelompokSet[$k] = true;
            }
            foreach ($f['units'] as $u) {
                $unitSet[$u] = true;
            }
            if (! empty($f['prefix'])) {
                $prefixSet[$f['prefix']] = true;
            }
        }
        $kelompokList = array_keys($kelompokSet);
        $unitList = array_keys($unitSet);
        sort($unitList, SORT_NATURAL);
        $prefixList = array_keys($prefixSet);
        sort($prefixList);

        return view('dashboard.print-ik', [
            'files' => $library['files'],
            'error' => $library['error'],
            'fetchedAt' => $library['fetched_at'],
            'folderUrl' => $library['folder_url'],
            'kelompokList' => $kelompokList,
            'unitList' => $unitList,
            'prefixList' => $prefixList,
            'lastSync' => $this->dashboard->getLastSync(),
        ]);
    }

    public function printIkFile(Request $request, string $fileId)
    {
        $file = $this->driveIk->findAllowedFile($fileId);
        if (! $file) {
            abort(404, 'File IK tidak ditemukan di folder Google Drive.');
        }

        $downloadUrl = "https://drive.usercontent.google.com/download?id={$fileId}&export=download&confirm=t";
        $resp = Http::timeout(60)
            ->withHeaders(['User-Agent' => 'SPINDO-IK-Dashboard/1.0'])
            ->get($downloadUrl);

        if (! $resp->successful()) {
            abort(502, 'Gagal mengambil file PDF dari Google Drive (HTTP '.$resp->status().').');
        }

        $body = $resp->body();
        $isPdf = str_starts_with($body, '%PDF');
        // Vercel Functions response body cap is 4.5 MB; redirect larger PDFs directly to Drive
        if (! $isPdf || strlen($body) > 4_200_000) {
            return redirect()->away($request->boolean('download') ? $downloadUrl : $file['drive_view_url']);
        }

        $safeName = preg_replace('/[^A-Za-z0-9._()\s-]/', '', $file['file_name']) ?: ($fileId.'.pdf');
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($body, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$safeName.'"',
            'Cache-Control' => 'public, max-age=3600',
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    public function draft(Request $request)
    {
        $scope = (string) $request->query('scope', 'all');
        $data = $this->dashboard->getDraftsData($scope);
        $ikIndex = $this->driveIk->buildFileIndex(false);
        foreach ($data['drafts'] ?? [] as $draft) {
            foreach ($draft->items as &$item) {
                $item['ik_file'] = $this->driveIk->matchDocument($item['noDok'] ?? '', $ikIndex);
            }
            unset($item);
        }
        $data['ikDriveFolderUrl'] = $ikIndex['folder_url'];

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
