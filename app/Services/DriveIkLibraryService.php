<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DriveIkLibraryService
{
    public function getFolderId(): string
    {
        return trim((string) config('spindo.ik_drive_folder_id', '16Uudl6SUY2v_p8WOCOLH3EUe8ZOtiioR'));
    }

    /**
     * Fetch and enrich all IK PDF files from the public Google Drive folder.
     *
     * @return array{files: array<int, array<string, mixed>>, error: ?string, fetched_at: string, folder_url: string}
     */
    public function listIkFiles(bool $refresh = false): array
    {
        $folderId = $this->getFolderId();
        $cacheKey = 'spindo_drive_ik_files_'.$folderId;

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! empty($cached['files'])) {
            return $cached;
        }

        $result = $this->fetchFromDrive($folderId);
        if (! empty($result['files'])) {
            Cache::put($cacheKey, $result, now()->addMinutes(15));
        }

        return $result;
    }

    /**
     * Find a specific file entry inside the allowed IK folder (prevents arbitrary Drive file proxying).
     */
    public function findAllowedFile(string $fileId): ?array
    {
        if (! preg_match('/^[a-zA-Z0-9_-]{10,80}$/', $fileId)) {
            return null;
        }
        $list = $this->listIkFiles(false);
        foreach ($list['files'] as $f) {
            if (($f['id'] ?? '') === $fileId) {
                return $f;
            }
        }
        // Retry fresh fetch once in case a brand-new PDF was just uploaded to Drive
        $fresh = $this->listIkFiles(true);
        foreach ($fresh['files'] as $f) {
            if (($f['id'] ?? '') === $fileId) {
                return $f;
            }
        }

        return null;
    }

    /**
     * Build a fast lookup index of all Drive IK files keyed by full normalized code and canonical short code.
     *
     * @return array{by_full: array<string, array<string, mixed>>, by_short: array<string, array<string, mixed>>, total: int, folder_url: string, error: ?string}
     */
    public function buildFileIndex(bool $refresh = false): array
    {
        $library = $this->listIkFiles($refresh);
        $byFull = [];
        $byShort = [];

        foreach ($library['files'] as $f) {
            $compact = [
                'id' => $f['id'],
                'file_name' => $f['file_name'],
                'no_dok' => $f['no_dok'],
                'title' => $f['title'],
                'rev' => $f['rev'],
                'drive_view_url' => $f['drive_view_url'],
                'drive_preview_url' => $f['drive_preview_url'],
                'proxy_inline_url' => $f['proxy_inline_url'],
                'proxy_download_url' => $f['proxy_download_url'],
            ];

            $noDok = (string) ($f['no_dok'] ?? '');
            if ($noDok !== '' && $noDok !== '—') {
                $fullNorm = $this->normalizeCode($noDok);
                if ($fullNorm !== '') {
                    if (! isset($byFull[$fullNorm]) || $this->revRank($compact['rev']) >= $this->revRank($byFull[$fullNorm]['rev'] ?? '')) {
                        $byFull[$fullNorm] = $compact;
                    }
                }
            }

            $shortKey = $this->extractShortCode($noDok !== '' && $noDok !== '—' ? $noDok : (string) ($f['file_name'] ?? ''));
            if ($shortKey !== '') {
                if (! isset($byShort[$shortKey]) || $this->revRank($compact['rev']) >= $this->revRank($byShort[$shortKey]['rev'] ?? '')) {
                    $byShort[$shortKey] = $compact;
                }
            }
        }

        return [
            'by_full' => $byFull,
            'by_short' => $byShort,
            'total' => count($library['files']),
            'folder_url' => $library['folder_url'],
            'error' => $library['error'],
        ];
    }

    /**
     * Match a document number (e.g. PRD/PP-SKF/IK/02-41) to its PDF file in the Google Drive IK folder.
     */
    public function matchDocument(?string $noDok, ?array $index = null): ?array
    {
        $raw = trim((string) $noDok);
        if ($raw === '' || $raw === '-' || $raw === '—') {
            return null;
        }

        $index = $index ?? $this->buildFileIndex(false);
        $fullNorm = $this->normalizeCode($raw);
        if ($fullNorm !== '' && isset($index['by_full'][$fullNorm])) {
            return $index['by_full'][$fullNorm];
        }

        $shortKey = $this->extractShortCode($raw);
        if ($shortKey !== '' && isset($index['by_short'][$shortKey])) {
            return $index['by_short'][$shortKey];
        }

        return null;
    }

    public function extractShortCode(string $code): string
    {
        if (preg_match('/(?:^|[^A-Z0-9])(IK)[-_\/.\s]?(\d{1,3})[-_.](\d{1,3})(?:$|[^0-9])/i', $code, $m)) {
            return sprintf('IK-%d-%d', (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/(?:^|[^A-Z0-9])(P)[-_\/](\d{1,3})[-_.](\d{1,3})(?:$|[^0-9])/i', $code, $m)) {
            return sprintf('P-%d-%d', (int) $m[2], (int) $m[3]);
        }

        return '';
    }

    private function revRank(string $rev): int
    {
        return is_numeric($rev) ? (int) $rev : -1;
    }

    private function fetchFromDrive(string $folderId): array
    {
        $folderUrl = 'https://drive.google.com/drive/folders/'.$folderId;
        $fetchedAt = now()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB';

        try {
            $url = "https://drive.google.com/embeddedfolderview?id={$folderId}#list";
            $resp = Http::timeout(25)
                ->withHeaders(['User-Agent' => 'SPINDO-IK-Dashboard/1.0'])
                ->get($url);

            if (! $resp->successful()) {
                return [
                    'files' => [],
                    'error' => 'Google Drive mengembalikan HTTP '.$resp->status().'. Pastikan folder sharing = Anyone with the link (Viewer).',
                    'fetched_at' => $fetchedAt,
                    'folder_url' => $folderUrl,
                ];
            }

            $html = $resp->body();
            preg_match_all(
                '/<div class="flip-entry" id="entry-([a-zA-Z0-9_-]+)"[^>]*>.*?<a href="([^"]+)"[^>]*>.*?<div class="flip-entry-title">([^<]+)<\/div>(?:.*?<div class="flip-entry-last-modified"><div>([^<]*)<\/div>)?/s',
                $html,
                $matches,
                PREG_SET_ORDER
            );

            // Build lookup from ik_master_documents to tag machines/kelompoks automatically
            $masterLookup = $this->buildMasterLookup();

            $files = [];
            foreach ($matches as $m) {
                $id = $m[1];
                $href = $m[2];
                if (str_contains($href, '/folders/')) {
                    continue;
                }

                $rawName = html_entity_decode(trim($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $modified = trim(html_entity_decode($m[4] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $parsed = $this->parseFilename($rawName);

                // Enrich with matched units & kelompoks from Neon ik_master_documents
                $matched = $this->matchMaster($parsed['code_norm'], $parsed['short_code'], $masterLookup);

                $files[] = [
                    'id' => $id,
                    'file_name' => $rawName,
                    'no_dok' => $parsed['no_dok'],
                    'title' => $parsed['title'],
                    'rev' => $parsed['rev'],
                    'prefix' => $parsed['prefix'],
                    'ext' => $parsed['ext'],
                    'modified' => $modified ?: '—',
                    'kelompoks' => $matched['kelompoks'],
                    'units' => $matched['units'],
                    'is_tubing' => $matched['is_tubing'],
                    'units_text' => implode(', ', $matched['units']),
                    'kelompok_text' => implode(', ', $matched['kelompoks']),
                    'drive_view_url' => "https://drive.google.com/file/d/{$id}/view",
                    'drive_preview_url' => "https://drive.google.com/file/d/{$id}/preview",
                    'proxy_inline_url' => route('print-ik.file', ['fileId' => $id]),
                    'proxy_download_url' => route('print-ik.file', ['fileId' => $id, 'download' => 1]),
                ];
            }

            usort($files, fn ($a, $b) => strnatcasecmp($a['no_dok'].$a['file_name'], $b['no_dok'].$b['file_name']));

            return [
                'files' => $files,
                'error' => null,
                'fetched_at' => $fetchedAt,
                'folder_url' => $folderUrl,
            ];
        } catch (Throwable $e) {
            return [
                'files' => [],
                'error' => 'Gagal membaca folder Google Drive: '.$e->getMessage(),
                'fetched_at' => $fetchedAt,
                'folder_url' => $folderUrl,
            ];
        }
    }

    private function parseFilename(string $rawName): array
    {
        $ext = 'PDF';
        $base = $rawName;
        if (preg_match('/\.([a-zA-Z0-9]{2,5})$/', $rawName, $em)) {
            $ext = strtoupper($em[1]);
            $base = preg_replace('/\.([a-zA-Z0-9]{2,5})$/', '', $rawName);
        }

        // Extract Rev from filename (e.g. REV01, Rev 04, Rev 1)
        $rev = '';
        if (preg_match('/\bREV[\s._-]*(\d+)\b/i', $base, $rm)) {
            $rev = ltrim($rm[1], '0') === '' ? '0' : ltrim($rm[1], '0');
        }

        // Extract document code prefix like PDT-PP-SKF-IK-02-06 or PRD-PP-SKF-IK-02-15
        $noDok = '';
        $prefix = 'LAINNYA';
        $shortCode = '';
        $title = $base;

        if (preg_match('/^([A-Z]{2,4}[-_\/][A-Z]{2,4}[-_\/][A-Z]{2,5}[-_\/][A-Z]{1,4}[-_\/]\d{1,3}(?:[-_.]\d{1,3})?)\s*(.*)$/i', trim($base), $cm)) {
            $rawCode = strtoupper($cm[1]);
            $prefix = explode('-', str_replace(['/', '_'], '-', $rawCode))[0] ?? 'IK';
            // Format nicely as XXX/XX-XXX/IK/00-00
            $parts = preg_split('/[-_\/]/', $rawCode);
            if (count($parts) >= 6) {
                $noDok = "{$parts[0]}/{$parts[1]}-{$parts[2]}/{$parts[3]}/{$parts[4]}-{$parts[5]}";
                $shortCode = "{$parts[3]}-{$parts[4]}-{$parts[5]}";
            } else {
                $noDok = $rawCode;
                $shortCode = $rawCode;
            }
            $title = trim($cm[2]);
        } else {
            if (preg_match('/^([A-Z]{2,4})[-_\s\/]/i', trim($base), $pm)) {
                $prefix = strtoupper($pm[1]);
            }
        }

        // Clean redundant leading "IK" and trailing "REV xx" from display title
        $title = preg_replace('/^IK\s+/i', '', trim($title));
        $title = preg_replace('/\s*\bREV[\s._-]*\d+\b\s*$/i', '', trim($title));
        $title = trim($title, " \t\n\r\0\x0B-_");
        if ($title === '') {
            $title = $base;
        }

        $codeNorm = $this->normalizeCode($noDok ?: $rawName);

        return [
            'no_dok' => $noDok ?: '—',
            'title' => $title,
            'rev' => $rev,
            'prefix' => $prefix,
            'ext' => $ext,
            'code_norm' => $codeNorm,
            'short_code' => strtoupper($shortCode),
        ];
    }

    private function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code));
    }

    private function buildMasterLookup(): array
    {
        $byFull = [];
        $byShort = [];
        if (! Schema::hasTable('ik_master_documents')) {
            return ['full' => [], 'short' => []];
        }

        try {
            $rows = DB::table('ik_master_documents')
                ->where('no_dokumen', '!=', '')
                ->select('no_dokumen', 'kelompok', 'unit_dashboard')
                ->get();

            foreach ($rows as $r) {
                $norm = $this->normalizeCode($r->no_dokumen);
                if ($norm !== '') {
                    $byFull[$norm]['kelompoks'][$r->kelompok] = true;
                    $byFull[$norm]['units'][$r->unit_dashboard] = true;
                }
                if (preg_match('/(IK|P)[-_\/]?(\d{1,3})[-_.](\d{1,3})/i', $r->no_dokumen, $sm)) {
                    $sk = strtoupper("{$sm[1]}-{$sm[2]}-{$sm[3]}");
                    $byShort[$sk]['kelompoks'][$r->kelompok] = true;
                    $byShort[$sk]['units'][$r->unit_dashboard] = true;
                }
            }
        } catch (Throwable) {
        }

        return ['full' => $byFull, 'short' => $byShort];
    }

    private function matchMaster(string $codeNorm, string $shortCode, array $lookup): array
    {
        $hit = $lookup['full'][$codeNorm] ?? ($shortCode !== '' ? ($lookup['short'][$shortCode] ?? null) : null);
        if (! $hit) {
            return ['kelompoks' => [], 'units' => [], 'is_tubing' => false];
        }

        $kelompoks = array_keys($hit['kelompoks'] ?? []);
        $units = array_keys($hit['units'] ?? []);
        sort($units, SORT_NATURAL);
        $isTubing = false;
        foreach ($kelompoks as $k) {
            if (str_contains(strtolower($k), 'tubing')) {
                $isTubing = true;
                break;
            }
        }

        return [
            'kelompoks' => $kelompoks,
            'units' => $units,
            'is_tubing' => $isTubing,
        ];
    }
}
