<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\FileVersion;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Encryption\ConfidentialFileEncryption;
use App\Services\Encryption\DecryptionFailedException;
use App\Services\Encryption\FileCipher;
use App\Services\FileContentUrl;
use App\Services\FileVersionContent;
use App\Services\SensitiveActionAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menyajikan isi berkas lewat signed URL (US-11). Tanda tangan dicek middleware `signed`; di sini dicek
 * pemilik dan sesinya, lalu hak akses diperiksa ulang karena bisa berubah sejak tautan dibuat.
 * Setiap buka (pratinjau) dan unduh tercatat di log audit.
 */
class FileContentController extends Controller
{
    public function show(
        File $file,
        FileVersion $version,
        string $mode,
        FileContentUrl $contentUrl,
        AuditLogger $auditLogger,
        FileVersionContent $fileContent,
        FileCipher $cipher,
        SensitiveActionAlerts $alerts,
        Request $request,
    ): StreamedResponse {
        abort_unless($contentUrl->isBoundToCurrentSession(), 403, 'Tautan ini bukan milik sesi Anda.');

        $isPreview = $mode === FileContentUrl::ModePreview;

        Gate::authorize($isPreview ? 'preview' : 'download', [$file, $version]);

        // Tanpa kunci, isi Rahasia tidak pernah disajikan (US-12).
        abort_if($version->is_encrypted && ! $cipher->isAvailable(), 503, ConfidentialFileEncryption::KeyMissingMessage);

        $auditLogger->record($isPreview ? AuditAction::FileViewed : AuditAction::FileDownloaded, $file, [
            'version' => $version->version_number,
            'version_id' => $version->id,
        ]);

        if (! $isPreview) {
            $this->alertOnUnusualDownloadVolume($request->user(), $auditLogger, $alerts);
        }

        return response()->stream(function () use ($fileContent, $version): void {
            try {
                foreach ($fileContent->read($version) as $chunk) {
                    echo $chunk;
                }
            } catch (DecryptionFailedException $exception) {
                // Header sudah terkirim; unduhan berhenti lebih pendek dari Content-Length sehingga browser menandainya gagal.
                report($exception);
            }
        }, 200, [
            'Content-Type' => $version->mime_type,
            'Content-Length' => $version->size,
            'Content-Disposition' => $this->contentDisposition($isPreview ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT, $file->original_name),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Lebih dari batas unduhan dalam jendela waktu oleh satu akun (r2 6.7) dicatat dan diperingatkan sekali per jendela.
     */
    private function alertOnUnusualDownloadVolume(User $user, AuditLogger $auditLogger, SensitiveActionAlerts $alerts): void
    {
        ['threshold' => $threshold, 'window_minutes' => $windowMinutes] = config('berkas.download_alert');

        $count = AuditLog::query()
            ->where('user_id', $user->id)
            ->where('action', AuditAction::FileDownloaded)
            ->where('occurred_at', '>=', now()->subMinutes($windowMinutes))
            ->count();

        if ($count <= $threshold || ! Cache::add("unduhan-tidak-wajar.{$user->id}", true, now()->addMinutes($windowMinutes))) {
            return;
        }

        $auditLogger->record(AuditAction::UnusualDownloadVolume, $user, ['count' => $count, 'window_minutes' => $windowMinutes]);
        $alerts->send(AuditAction::UnusualDownloadVolume, "{$count} unduhan dalam {$windowMinutes} menit oleh satu akun.", $user);
    }

    /**
     * Nama asli dipakai apa adanya lewat filename* (UTF-8, di-encode), dengan cadangan ASCII yang hanya
     * berisi karakter cetak aman. Karakter kontrol dibuang agar header tidak bisa disisipi baris baru.
     */
    private function contentDisposition(string $disposition, string $name): string
    {
        $safeName = preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '_', $name) ?? '';
        $safeName = $safeName !== '' ? $safeName : 'berkas';

        $fallback = preg_replace('/[^\x20-\x7E]/', '_', Str::ascii($safeName)) ?? '';
        $fallback = str_replace(['"', '%', ';'], '_', $fallback);

        return HeaderUtils::makeDisposition($disposition, $safeName, $fallback !== '' ? $fallback : 'berkas');
    }
}
