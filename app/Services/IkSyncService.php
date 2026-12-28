<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class IkSyncService
{
    public function triggerSync(bool $force = false): array
    {
        $rustUrl = trim((string) config('spindo.rust_sync_url', ''));
        $token = trim((string) config('spindo.sync_secret_token', ''));

        if ($rustUrl !== '' && $token !== '') {
            try {
                $sep = str_contains($rustUrl, '?') ? '&' : '?';
                $targetUrl = $rustUrl.$sep.'source=manual'.($force ? '&force=1' : '');

                $resp = Http::timeout(120)
                    ->withToken($token)
                    ->acceptJson()
                    ->post($targetUrl);

                if ($resp->successful()) {
                    $json = $resp->json() ?? [];

                    return [
                        'ok' => true,
                        'engine' => 'rust',
                        'data' => $json,
                        'message' => $json['message'] ?? 'Sinkronisasi Rust berhasil dijalankan.',
                    ];
                }

                return [
                    'ok' => false,
                    'engine' => 'rust',
                    'message' => 'Rust Sync Engine mengembalikan HTTP '.$resp->status().': '.substr($resp->body(), 0, 240),
                ];
            } catch (Throwable $e) {
                return [
                    'ok' => false,
                    'engine' => 'rust',
                    'message' => 'Gagal menghubungi Rust Sync Engine: '.$e->getMessage(),
                ];
            }
        }

        // Local PHP fallback when RUST_SYNC_URL is not configured (e.g., local SQLite dev)
        return $this->syncDirectlyViaPhp($force);
    }

    public function syncDirectlyViaPhp(bool $force = false): array
    {
        $started = microtime(true);
        $spreadsheetId = config('spindo.spreadsheet_id');
        $sheets = ['Kelompok', 'Master', 'Audit', 'Override', 'Draft'];
        $raw = [];
        $hashCtx = hash_init('sha256');

        try {
            foreach ($sheets as $sheet) {
                $url = "https://docs.google.com/spreadsheets/d/{$spreadsheetId}/gviz/tq?tqx=out:csv&sheet=".rawurlencode($sheet);
                $resp = Http::timeout(45)->get($url);
                if (! $resp->successful()) {
                    throw new \RuntimeException("HTTP {$resp->status()} saat mengambil sheet {$sheet}");
                }
                $body = $resp->body();
                hash_update($hashCtx, $sheet."\n".$body."\n---\n");
                $raw[$sheet] = $body;
            }
            $sourceHash = hash_final($hashCtx);

            if (! $force) {
                $prev = DB::table('ik_sync_logs')->where('status', 'success')->orderByDesc('id')->value('source_hash');
                if ($prev === $sourceHash) {
                    $ms = (int) round((microtime(true) - $started) * 1000);
                    $msg = 'Data Google Sheets tidak berubah (hash sama), sinkronisasi dilewati.';
                    DB::table('ik_sync_logs')->insert([
                        'spreadsheet_id' => $spreadsheetId,
                        'triggered_by' => 'php-fallback',
                        'source_hash' => $sourceHash,
                        'status' => 'skipped',
                        'duration_ms' => $ms,
                        'message' => $msg,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return ['ok' => true, 'engine' => 'php', 'message' => $msg];
                }
            }

            $now = now();
            $kelompokRows = $this->parseCsvRows($raw['Kelompok']);
            $lookup = [];
            $kelompokInsert = [];
            $order = 1;
            foreach ($kelompokRows as $r) {
                $kel = trim($r[0] ?? '');
                $unit = trim($r[1] ?? '');
                $mesin = trim($r[2] ?? '');
                if ($kel === '' && $unit === '' && $mesin === '') {
                    continue;
                }
                $unit = $unit !== '' ? $unit : $mesin;
                $mesin = $mesin !== '' ? $mesin : $unit;
                $lookup[strtolower($mesin)] = [$kel, $unit];
                $lookup[strtolower($unit)] ??= [$kel, $unit];
                $kelompokInsert[] = [
                    'kelompok' => $kel,
                    'unit_dashboard' => $unit,
                    'mesin_master' => $mesin,
                    'is_tubing' => str_contains(strtolower($kel), 'tubing'),
                    'sort_order' => $order++,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $resolve = function (string $area, string $mesin) use ($lookup): array {
                $k = strtolower(trim($mesin));
                if (isset($lookup[$k])) {
                    return $lookup[$k];
                }
                $a = strtolower(trim($area));
                if (str_contains($a, 'tubing 1') || str_contains($a, 'ekspansi')) {
                    $kel = 'Tubing Ekspansi';
                } elseif (str_contains($a, 'tubing 2') || str_contains($a, 'eksisting')) {
                    $kel = 'Tubing Eksisting';
                } elseif (str_contains($a, 'tubing')) {
                    $kel = preg_match('/50[789]|502|varnish/', $k) ? 'Tubing Ekspansi' : 'Tubing Eksisting';
                } elseif (str_contains($a, 'repro.a1')) {
                    $kel = 'Repro Area 1';
                } elseif (str_contains($a, 'repro.a2')) {
                    $kel = 'Repro Area 2';
                } elseif (str_contains($a, 'repro.a3')) {
                    $kel = 'Repro Area 3';
                } elseif (str_contains($a, 'workshop')) {
                    $kel = 'Workshop';
                } elseif (str_contains($a, 'quality')) {
                    $kel = 'Quality';
                } else {
                    $kel = trim($area) !== '' ? trim($area) : 'Lainnya';
                }

                return [$kel, trim($mesin) !== '' ? trim($mesin) : $kel];
            };

            $masterInsert = [];
            foreach ($this->parseCsvRows($raw['Master']) as $idx => $r) {
                $area = trim($r[0] ?? '');
                $mesin = trim($r[1] ?? '');
                $jenis = trim($r[2] ?? '');
                $nama = trim($r[4] ?? '');
                if ($area === '' && $mesin === '' && $nama === '') {
                    continue;
                }
                [$kel, $unit] = $resolve($area, $mesin);
                $katUtama = (str_contains(strtolower($jenis), 'daily check') || str_contains(strtolower($jenis), 'check sheet')) ? 'Daily Check' : 'Dokumen Kerja';
                $masterInsert[] = [
                    'row_index' => $idx + 2,
                    'area' => $area,
                    'mesin' => $mesin,
                    'unit_dashboard' => $unit,
                    'kelompok' => $kel,
                    'jenis_dokumen' => $jenis,
                    'kategori_utama' => $katUtama,
                    'no_dokumen' => trim($r[3] ?? ''),
                    'nama_dokumen' => $nama,
                    'rev' => trim($r[5] ?? ''),
                    'tanggal_dok' => trim($r[6] ?? ''),
                    'pic' => trim($r[7] ?? ''),
                    'lokasi_dok' => trim($r[8] ?? ''),
                    'kategori' => trim($r[9] ?? ''),
                    'keterangan' => trim($r[10] ?? ''),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $auditInsert = [];
            foreach ($this->parseCsvRows($raw['Audit']) as $idx => $r) {
                $auditId = trim($r[0] ?? '');
                $tglRaw = trim($r[1] ?? '');
                $area = trim($r[2] ?? '');
                $mesin = trim($r[3] ?? '');
                $jenis = trim($r[4] ?? '');
                $nama = trim($r[6] ?? '');
                if ($auditId === '' && $area === '' && $nama === '') {
                    continue;
                }
                $waktuCek = trim($r[19] ?? '');
                $month = $this->extractMonth($tglRaw, $waktuCek, $auditId);
                [$kel, $unit] = $resolve($area, $mesin);
                $katUtama = (str_contains(strtolower($jenis), 'daily check') || str_contains(strtolower($jenis), 'check sheet')) ? 'Daily Check' : 'Dokumen Kerja';
                $status = strtoupper(trim($r[11] ?? ''));
                if (! in_array($status, ['V', 'O', 'X', ''], true)) {
                    $status = substr($status, 0, 1);
                }
                $evUrl = trim($r[13] ?? '');
                $evId = '';
                if (preg_match('#/d/([a-zA-Z0-9_-]{10,})#', $evUrl, $m)) {
                    $evId = $m[1];
                } elseif (preg_match('/[?&]id=([a-zA-Z0-9_-]{10,})/', $evUrl, $m)) {
                    $evId = $m[1];
                }
                $auditInsert[] = [
                    'row_index' => $idx + 2,
                    'audit_id' => $auditId,
                    'tanggal_audit_raw' => $tglRaw,
                    'audit_month' => $month,
                    'area' => $area,
                    'mesin' => $mesin,
                    'unit_dashboard' => $unit,
                    'kelompok' => $kel,
                    'jenis_dokumen' => $jenis,
                    'kategori_utama' => $katUtama,
                    'no_dokumen' => trim($r[5] ?? ''),
                    'nama_dokumen' => $nama,
                    'rev_dok' => trim($r[7] ?? ''),
                    'tanggal_dok' => trim($r[8] ?? ''),
                    'pic' => trim($r[9] ?? ''),
                    'lokasi_dokumen' => trim($r[10] ?? ''),
                    'status' => $status,
                    'temuan' => trim($r[12] ?? ''),
                    'evidence_url' => $evUrl,
                    'evidence_file_id' => $evId,
                    'keterangan' => trim($r[14] ?? ''),
                    'auditor' => trim($r[15] ?? ''),
                    'kode' => trim($r[16] ?? ''),
                    'direvisi' => trim($r[17] ?? ''),
                    'urutan_cek' => trim($r[18] ?? ''),
                    'waktu_cek' => $waktuCek,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $overrideInsert = [];
            foreach ($this->parseCsvRows($raw['Override']) as $r) {
                $bulan = trim($r[0] ?? '');
                $kel = trim($r[2] ?? '');
                if ($bulan === '' || $kel === '') {
                    continue;
                }
                $overrideInsert[] = [
                    'bulan' => $bulan,
                    'kategori' => trim($r[1] ?? 'Dokumen Kerja') ?: 'Dokumen Kerja',
                    'kelompok' => $kel,
                    'unit' => trim($r[3] ?? ''),
                    'diaudit' => (int) ($r[4] ?? 0),
                    'sesuai_v' => (int) ($r[5] ?? 0),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $draftMap = [];
            foreach ($this->parseCsvRows($raw['Draft']) as $r) {
                $key = trim($r[0] ?? '');
                $area = trim($r[1] ?? '');
                $mesin = trim($r[2] ?? '');
                if ($key === '' && $area === '' && $mesin === '') {
                    continue;
                }
                [$kel, $unit] = $resolve($area, $mesin);
                $decoded = json_decode($r[5] ?? '{}', true) ?: [];
                $items = is_array($decoded['items'] ?? null) ? $decoded['items'] : [];
                $cv = $co = $cx = 0;
                foreach ($items as $it) {
                    $st = strtoupper(trim($it['status'] ?? ''));
                    if ($st === 'V') {
                        $cv++;
                    } elseif ($st === 'O') {
                        $co++;
                    } elseif ($st === 'X') {
                        $cx++;
                    }
                }
                $draftMap[$key] = [
                    'draft_key' => $key,
                    'area' => $area,
                    'mesin' => $mesin,
                    'unit_dashboard' => $unit,
                    'kelompok' => $kel,
                    'audit_id' => trim($r[3] ?? ''),
                    'updated_at_text' => trim($r[4] ?? ''),
                    'auditor' => trim($decoded['auditor'] ?? ''),
                    'total_items' => count($items),
                    'count_v' => $cv,
                    'count_o' => $co,
                    'count_x' => $cx,
                    'items_json' => json_encode($items, JSON_UNESCAPED_UNICODE),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            $draftInsert = array_values($draftMap);

            DB::transaction(function () use ($kelompokInsert, $masterInsert, $auditInsert, $overrideInsert, $draftInsert) {
                DB::table('ik_kelompok_units')->delete();
                DB::table('ik_master_documents')->delete();
                DB::table('ik_audit_records')->delete();
                DB::table('ik_monthly_overrides')->delete();
                DB::table('ik_audit_drafts')->delete();

                foreach (array_chunk($kelompokInsert, 200) as $c) {
                    DB::table('ik_kelompok_units')->insert($c);
                }
                foreach (array_chunk($masterInsert, 200) as $c) {
                    DB::table('ik_master_documents')->insert($c);
                }
                foreach (array_chunk($auditInsert, 150) as $c) {
                    DB::table('ik_audit_records')->insert($c);
                }
                foreach (array_chunk($overrideInsert, 200) as $c) {
                    DB::table('ik_monthly_overrides')->insert($c);
                }
                foreach (array_chunk($draftInsert, 50) as $c) {
                    DB::table('ik_audit_drafts')->insert($c);
                }

                // Re-insert manually added web findings
                if (\Illuminate\Support\Facades\Schema::hasTable('ik_manual_audits')) {
                    $manuals = DB::table('ik_manual_audits')->get();
                    foreach ($manuals as $m) {
                        DB::table('ik_audit_records')->insert([
                            'row_index' => -((int) $m->id),
                            'audit_id' => $m->audit_id,
                            'tanggal_audit_raw' => $m->tanggal_audit_raw,
                            'audit_month' => $m->audit_month,
                            'area' => $m->area,
                            'mesin' => $m->mesin,
                            'unit_dashboard' => $m->unit_dashboard,
                            'kelompok' => $m->kelompok,
                            'jenis_dokumen' => $m->jenis_dokumen,
                            'kategori_utama' => $m->kategori_utama,
                            'no_dokumen' => $m->no_dokumen,
                            'nama_dokumen' => $m->nama_dokumen,
                            'rev_dok' => $m->rev_dok,
                            'tanggal_dok' => $m->tanggal_dok,
                            'pic' => $m->pic,
                            'lokasi_dokumen' => $m->lokasi_dokumen,
                            'status' => $m->status,
                            'temuan' => $m->temuan,
                            'evidence_url' => $m->evidence_url,
                            'evidence_file_id' => $m->evidence_file_id,
                            'keterangan' => $m->keterangan,
                            'auditor' => $m->auditor,
                            'kode' => '',
                            'direvisi' => $m->direvisi,
                            'urutan_cek' => '',
                            'waktu_cek' => $m->tanggal_audit_raw,
                            'created_at' => $m->created_at,
                            'updated_at' => $m->updated_at,
                        ]);
                    }
                }

                // Re-apply persistent manual web edits
                if (\Illuminate\Support\Facades\Schema::hasTable('ik_audit_edits')) {
                    $edits = DB::table('ik_audit_edits')->get();
                    foreach ($edits as $e) {
                        $patch = [
                            'status' => $e->status,
                            'temuan' => $e->temuan,
                            'keterangan' => $e->keterangan,
                            'lokasi_dokumen' => $e->lokasi_dokumen,
                            'pic' => $e->pic,
                            'rev_dok' => $e->rev_dok,
                            'auditor' => $e->auditor,
                            'evidence_url' => $e->evidence_url,
                            'evidence_file_id' => $e->evidence_file_id,
                            'direvisi' => $e->direvisi,
                            'updated_at' => $e->updated_at,
                        ];
                        if (! empty($e->no_dokumen)) {
                            $patch['no_dokumen'] = $e->no_dokumen;
                        }
                        DB::table('ik_audit_records')
                            ->where('audit_id', $e->audit_id)
                            ->where('row_index', $e->row_index)
                            ->update($patch);
                    }
                }
            });

            $ms = (int) round((microtime(true) - $started) * 1000);
            $total = count($kelompokInsert) + count($masterInsert) + count($auditInsert) + count($overrideInsert) + count($draftInsert);
            $msg = sprintf(
                'Sinkronisasi selesai: %d kelompok, %d master, %d audit, %d override, %d draft (%d total baris) dalam %d ms.',
                count($kelompokInsert), count($masterInsert), count($auditInsert), count($overrideInsert), count($draftInsert), $total, $ms
            );

            DB::table('ik_sync_logs')->insert([
                'spreadsheet_id' => $spreadsheetId,
                'triggered_by' => 'php-fallback',
                'source_hash' => $sourceHash,
                'status' => 'success',
                'kelompok_count' => count($kelompokInsert),
                'master_count' => count($masterInsert),
                'audit_count' => count($auditInsert),
                'override_count' => count($overrideInsert),
                'draft_count' => count($draftInsert),
                'total_rows' => $total,
                'duration_ms' => $ms,
                'message' => $msg,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['ok' => true, 'engine' => 'php', 'message' => $msg];
        } catch (Throwable $e) {
            return ['ok' => false, 'engine' => 'php', 'message' => $e->getMessage()];
        }
    }

    private function parseCsvRows(string $csv): array
    {
        $fp = fopen('php://temp', 'r+');
        fwrite($fp, $csv);
        rewind($fp);
        $rows = [];
        $first = true;
        while (($row = fgetcsv($fp)) !== false) {
            if ($first) {
                $first = false;

                continue;
            }
            $rows[] = $row;
        }
        fclose($fp);

        return $rows;
    }

    private function extractMonth(string $tgl, string $waktu, string $auditId): string
    {
        foreach ([$tgl, $waktu] as $cand) {
            if (preg_match('/(20\d{2})[-\/](\d{1,2})[-\/]\d{1,2}/', $cand, $m)) {
                $mo = (int) $m[2];
                if ($mo >= 1 && $mo <= 12) {
                    return sprintf('%s-%02d', $m[1], $mo);
                }
            }
            if (preg_match('/\d{1,2}[-\/](\d{1,2})[-\/](20\d{2})/', $cand, $m)) {
                $mo = (int) $m[1];
                if ($mo >= 1 && $mo <= 12) {
                    return sprintf('%s-%02d', $m[2], $mo);
                }
            }
        }
        if (preg_match('/AUD-(20\d{2})(\d{2})/', $auditId, $m)) {
            return $m[1].'-'.$m[2];
        }

        return '';
    }
}
