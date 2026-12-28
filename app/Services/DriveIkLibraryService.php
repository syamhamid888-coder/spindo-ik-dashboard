<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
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
     * Fetch and enrich all IK PDF files from the public Google Drive folder AND its subfolders.
     *
     * @return array{files: array<int, array<string, mixed>>, error: ?string, fetched_at: string, folder_url: string}
     */
    public function listIkFiles(bool $refresh = false): array
    {
        $folderId = $this->getFolderId();
        $cacheKey = 'spindo_drive_ik_files_v2_'.$folderId;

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
     * Find a specific file entry inside the allowed IK folder tree (prevents arbitrary Drive file proxying).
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
     * @return array{by_full: array<string, array<string, mixed>>, by_short: array<string, array<string, mixed>>, options: array<int, array<string, mixed>>, total: int, folder_url: string, error: ?string}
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
                'folder' => $f['folder'] ?? 'Utama',
                'is_copy' => (bool) ($f['is_copy'] ?? false),
                'drive_view_url' => $f['drive_view_url'],
                'drive_preview_url' => $f['drive_preview_url'],
                'proxy_inline_url' => $f['proxy_inline_url'],
                'proxy_download_url' => $f['proxy_download_url'],
            ];

            $noDok = (string) ($f['no_dok'] ?? '');
            if ($noDok !== '' && $noDok !== '—') {
                $fullNorm = $this->normalizeCode($noDok);
                if ($fullNorm !== '') {
                    if (! isset($byFull[$fullNorm]) || $this->shouldPreferFile($compact, $byFull[$fullNorm])) {
                        $byFull[$fullNorm] = $compact;
                    }
                }
            }

            $shortKey = $this->extractShortCode($noDok !== '' && $noDok !== '—' ? $noDok : (string) ($f['file_name'] ?? ''));
            if ($shortKey !== '') {
                if (! isset($byShort[$shortKey]) || $this->shouldPreferFile($compact, $byShort[$shortKey])) {
                    $byShort[$shortKey] = $compact;
                }
            }
        }

        $options = array_values(array_map(fn ($item) => [
            'id' => $item['id'],
            'no_dok' => $item['no_dok'],
            'title' => $item['title'],
            'rev' => $item['rev'],
            'folder' => $item['folder'],
            'file_name' => $item['file_name'],
        ], $byFull));

        usort($options, fn ($a, $b) => strnatcasecmp($a['no_dok'], $b['no_dok']));

        return [
            'by_full' => $byFull,
            'by_short' => $byShort,
            'options' => $options,
            'total' => count($library['files']),
            'folder_url' => $library['folder_url'],
            'error' => $library['error'],
        ];
    }

    /**
     * Return deduplicated selectable IK document options strictly from the Google Drive IK folder.
     *
     * @return array<int, array{id: string, no_dok: string, title: string, rev: string, folder: string, file_name: string}>
     */
    public function getSelectableIkOptions(bool $refresh = false, ?array $index = null): array
    {
        $index = $index ?? $this->buildFileIndex($refresh);

        return $index['options'] ?? [];
    }

    /**
     * Strictly verify that a submitted document number exists in the Google Drive IK folder list.
     *
     * @return array<string, mixed>|null
     */
    public function findAllowedOptionByNoDok(string $noDok, ?array $index = null): ?array
    {
        $raw = trim($noDok);
        if ($raw === '' || $raw === '-' || $raw === '—') {
            return null;
        }

        $index = $index ?? $this->buildFileIndex(false);
        $fullNorm = $this->normalizeCode($raw);
        if ($fullNorm !== '' && isset($index['by_full'][$fullNorm])) {
            return $index['by_full'][$fullNorm];
        }

        // Retry with fresh fetch once in case a new IK was just uploaded to Drive
        $freshIndex = $this->buildFileIndex(true);
        if ($fullNorm !== '' && isset($freshIndex['by_full'][$fullNorm])) {
            return $freshIndex['by_full'][$fullNorm];
        }

        return null;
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

    public function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code));
    }

    private function shouldPreferFile(array $candidate, array $existing): bool
    {
        $candCopy = (bool) ($candidate['is_copy'] ?? false);
        $existCopy = (bool) ($existing['is_copy'] ?? false);
        // Prefer clean non-"Copy of" subfolder files over root copies
        if ($candCopy !== $existCopy) {
            return ! $candCopy;
        }

        return $this->revRank((string) ($candidate['rev'] ?? '')) >= $this->revRank((string) ($existing['rev'] ?? ''));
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
            $resp = Http::timeout(20)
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

            [$rootFiles, $subfolders] = $this->parseFolderEntries($resp->body(), 'Utama');

            $allRawEntries = $rootFiles;

            // Fetch all immediate subfolders concurrently (PRODUCTION, MTC, 11 QUALITY CONTROL, WHS, ENGINEERING, QA, etc.)
            if (! empty($subfolders)) {
                $poolResponses = Http::pool(function (Pool $pool) use ($subfolders) {
                    foreach ($subfolders as $sf) {
                        $pool->as($sf['id'])
                            ->timeout(20)
                            ->withHeaders(['User-Agent' => 'SPINDO-IK-Dashboard/1.0'])
                            ->get("https://drive.google.com/embeddedfolderview?id={$sf['id']}#list");
                    }
                });

                foreach ($subfolders as $sf) {
                    $subResp = $poolResponses[$sf['id']] ?? null;
                    if ($subResp && ! ($subResp instanceof Throwable) && $subResp->successful()) {
                        [$subFiles] = $this->parseFolderEntries($subResp->body(), $sf['name']);
                        foreach ($subFiles as $entry) {
                            $allRawEntries[] = $entry;
                        }
                    }
                }
            }

            // Build lookup from ik_master_documents to tag machines/kelompoks automatically
            $masterLookup = $this->buildMasterLookup();

            $filesById = [];
            foreach ($allRawEntries as $entry) {
                $id = $entry['id'];
                if (isset($filesById[$id])) {
                    continue;
                }

                $rawName = $entry['name'];
                $parsed = $this->parseFilename($rawName);
                $matched = $this->matchMaster($parsed['code_norm'], $parsed['short_code'], $masterLookup);

                $filesById[$id] = [
                    'id' => $id,
                    'file_name' => $rawName,
                    'folder' => $entry['folder'],
                    'is_copy' => $parsed['is_copy'],
                    'no_dok' => $parsed['no_dok'],
                    'title' => $parsed['title'],
                    'rev' => $parsed['rev'],
                    'prefix' => $parsed['prefix'],
                    'ext' => $parsed['ext'],
                    'modified' => $entry['modified'] ?: '—',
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

            $files = array_values($filesById);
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

    /**
     * Parse flip-entry file & subfolder nodes from Google Drive embeddedfolderview HTML.
     *
     * @return array{0: array<int, array{id: string, name: string, modified: string, folder: string}>, 1: array<int, array{id: string, name: string}>}
     */
    private function parseFolderEntries(string $html, string $folderLabel): array
    {
        preg_match_all(
            '/<div class="flip-entry" id="entry-([a-zA-Z0-9_-]+)"[^>]*>.*?<a href="([^"]+)"[^>]*>.*?<div class="flip-entry-title">([^<]+)<\/div>(?:.*?<div class="flip-entry-last-modified"><div>([^<]*)<\/div>)?/s',
            $html,
            $matches,
            PREG_SET_ORDER
        );

        $files = [];
        $subfolders = [];

        foreach ($matches as $m) {
            $id = $m[1];
            $href = $m[2];
            $rawName = html_entity_decode(trim($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $modified = trim(html_entity_decode($m[4] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if (str_contains($href, '/folders/')) {
                $subfolders[] = ['id' => $id, 'name' => $rawName];
                continue;
            }

            $files[] = [
                'id' => $id,
                'name' => $rawName,
                'modified' => $modified,
                'folder' => $folderLabel,
            ];
        }

        return [$files, $subfolders];
    }

    private function parseFilename(string $rawName): array
    {
        $ext = 'PDF';
        $base = $rawName;
        if (preg_match('/\.([a-zA-Z0-9]{2,5})$/', $rawName, $em)) {
            $ext = strtoupper($em[1]);
            $base = preg_replace('/\.([a-zA-Z0-9]{2,5})$/', '', $rawName);
        }

        // Detect and strip leading "Copy of " prefix so Drive copies still parse cleanly
        $isCopy = false;
        if (preg_match('/^copy\s+of\s+/i', trim($base))) {
            $isCopy = true;
            $base = preg_replace('/^copy\s+of\s+/i', '', trim($base));
        }

        // Extract Rev from filename (e.g. REV01, Rev 04, Rev 1)
        $rev = '';
        if (preg_match('/\bREV[\s._-]*(\d+)\b/i', $base, $rm)) {
            $rev = ltrim($rm[1], '0') === '' ? '0' : ltrim($rm[1], '0');
        }

        // Extract document code prefix like PDT-PP-SKF-IK-02-06 or PRD-PP-SKF-IK-02-15 or QCC-QM-SKF-IK-01-12
        $noDok = '';
        $prefix = 'LAINNYA';
        $shortCode = '';
        $title = $base;

        if (preg_match('/^([A-Z]{2,4}[-_\/][A-Z]{2,4}[-_\/][A-Z]{2,5}[-_\/][A-Z]{1,4}[-_\/]\d{1,3}(?:[-_.]\d{1,3})?)\s*(.*)$/i', trim($base), $cm)) {
            $rawCode = strtoupper($cm[1]);
            $prefix = explode('-', str_replace(['/', '_'], '-', $rawCode))[0] ?? 'IK';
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

        // Clean redundant leading "IK", wrapping parentheses, and trailing "REV xx" from display title
        $title = trim($title, " \t\n\r\0\x0B-_");
        $title = preg_replace('/\s*[-]?\s*\bREV[\s._-]*\d+\b\s*$/i', '', $title);
        $title = trim($title, " \t\n\r\0\x0B-_");
        if (str_starts_with($title, '(') && str_ends_with($title, ')')) {
            $title = trim(substr($title, 1, -1));
        }
        $title = preg_replace('/^IK\s+/i', '', trim($title));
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
            'is_copy' => $isCopy,
            'code_norm' => $codeNorm,
            'short_code' => strtoupper($shortCode),
        ];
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
        sort($kelompoks);
        sort($units);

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
