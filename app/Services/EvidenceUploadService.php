<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class EvidenceUploadService
{
    /**
     * Upload an evidence image to Vercel Blob (production) or local public/uploads (local dev).
     *
     * @return array{url: string, provider: string}
     */
    public function upload(UploadedFile $file, string $unit = 'general'): array
    {
        $mime = $file->getMimeType() ?: 'image/jpeg';
        $ext = strtolower($file->getClientOriginalExtension() ?: $this->extFromMime($mime));
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'pdf'], true)) {
            $ext = 'jpg';
        }

        $safeUnit = Str::slug($unit ?: 'tubing', '-');
        $datePrefix = now()->timezone('Asia/Jakarta')->format('Y-m');
        $filename = sprintf('%s-%s.%s', now()->timezone('Asia/Jakarta')->format('Ymd-His'), Str::random(6), $ext);
        $pathname = "evidence/{$datePrefix}/{$safeUnit}/{$filename}";

        $token = trim((string) config('spindo.blob_token', ''));

        if ($token !== '') {
            $bytes = file_get_contents($file->getRealPath());
            if ($bytes === false) {
                throw new RuntimeException('Gagal membaca file yang diupload.');
            }

            $resp = Http::timeout(60)
                ->withToken($token)
                ->withHeaders([
                    'x-api-version' => '7',
                    'x-content-type' => $mime,
                    'x-add-random-suffix' => '1',
                    'x-cache-control-max-age' => '31536000',
                ])
                ->withBody($bytes, $mime)
                ->put('https://blob.vercel-storage.com/'.$pathname);

            if (! $resp->successful()) {
                throw new RuntimeException('Upload ke Vercel Blob gagal (HTTP '.$resp->status().'): '.substr($resp->body(), 0, 220));
            }

            $url = (string) ($resp->json('url') ?? '');
            if ($url === '') {
                throw new RuntimeException('Vercel Blob tidak mengembalikan URL file.');
            }

            return ['url' => $url, 'provider' => 'vercel-blob'];
        }

        // Local development fallback (non-Vercel)
        $destDir = public_path('uploads/evidence/'.$datePrefix.'/'.$safeUnit);
        if (! is_dir($destDir)) {
            @mkdir($destDir, 0775, true);
        }
        $file->move($destDir, $filename);

        return [
            'url' => '/uploads/evidence/'.$datePrefix.'/'.$safeUnit.'/'.$filename,
            'provider' => 'local',
        ];
    }

    private function extFromMime(string $mime): string
    {
        return match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'application/pdf' => 'pdf',
            default => 'jpg',
        };
    }
}
