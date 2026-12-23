<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Models\File;
use App\Models\FileVersion;
use App\Services\AuditLogger;
use App\Services\Encryption\ConfidentialFileEncryption;
use App\Services\Encryption\FileCipher;
use App\Services\FileContentUrl;
use App\Services\FolderFileList;
use App\Services\Watermark\PageRenderFailedException;
use App\Services\Watermark\WatermarkedPageRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Mode baca saja untuk Pengurus Yayasan, PIC Unit, dan Peninjau Tamu (US-21, UC-11, KF-11), termasuk Pengurus Yayasan yang
 * membaca Permintaan Dokumen (US-48): setiap halaman disajikan
 * sebagai gambar ber-watermark nama, surel, dan waktu baca, lewat signed URL milik pengguna dan sesinya. PDF asli tidak
 * pernah dikirim; rute unduh dan pratinjau biasa menolak penerima ini kecuali Peninjau Tamu yang diizinkan mengunduh.
 */
class ReadOnlyFileController extends Controller
{
    private const string LoggedSessionKey = 'baca-saja.dicatat';

    public function show(Request $request, File $file, WatermarkedPageRenderer $renderer, FileContentUrl $contentUrl, FileCipher $cipher, FolderFileList $folderFileList): Response
    {
        Gate::authorize('readShared', $file);

        $user = $request->user();
        $version = $file->currentVersion;
        $pageUrls = [];
        $unavailable = null;

        try {
            abort_if($version->is_encrypted && ! $cipher->isAvailable(), 503, ConfidentialFileEncryption::KeyMissingMessage);
            $pageUrls = array_map(
                fn (int $page): string => $contentUrl->generatePage($file, $version, $user, $page),
                range(1, $renderer->pageCount($version)),
            );
        } catch (PageRenderFailedException $exception) {
            report($exception);
            $unavailable = 'Laporan belum bisa ditampilkan. Coba lagi nanti atau hubungi Admin IT.';
        }

        return Inertia::render('Dibagikan/Baca', [
            'file' => [
                'name' => $file->original_name,
                'classification' => $file->classification->value,
                'classification_label' => $file->classification->label(),
                'version_number' => $version->version_number,
            ],
            'pageUrls' => $pageUrls,
            'unavailable' => $unavailable,
            'back' => $file->folder->isRequestFolder() && $user->can('browse', $file->folder)
                ? ['href' => $folderFileList->folderUrl($file->folder), 'label' => "Kembali ke {$file->folder->name}"]
                : ['href' => route('dibagikan.index'), 'label' => 'Kembali ke Dibagikan kepada Saya'],
            'downloadUrl' => $user->can('download', [$file, $version]) ? route('berkas.versi.unduh', [$file, $version]) : null,
        ]);
    }

    /**
     * Satu halaman ber-watermark. Tampilan dicatat sekali per sesi per versi agar log audit tidak membengkak.
     */
    public function page(
        Request $request,
        File $file,
        FileVersion $version,
        int $page,
        FileContentUrl $contentUrl,
        WatermarkedPageRenderer $renderer,
        AuditLogger $auditLogger,
        FileCipher $cipher,
    ): HttpResponse {
        abort_unless($contentUrl->isBoundToCurrentSession(), 403, 'Tautan ini bukan milik sesi Anda.');
        Gate::authorize('readShared', $file);
        abort_unless($version->id === $file->current_version_id && $page >= 1, 404);
        abort_if($version->is_encrypted && ! $cipher->isAvailable(), 503, ConfidentialFileEncryption::KeyMissingMessage);

        $user = $request->user();
        $readAt = now(config('app.business_timezone'));

        try {
            $png = $renderer->render($version, $page, "{$user->name} · {$user->email} · {$readAt->format('d-m-Y H:i T')}");
        } catch (PageRenderFailedException $exception) {
            report($exception);
            abort(503, 'Halaman belum bisa ditampilkan. Coba lagi nanti.');
        }

        $loggedVersions = $request->session()->get(self::LoggedSessionKey, []);

        if (! in_array($version->id, $loggedVersions, true)) {
            $auditLogger->record(AuditAction::FileReadOnlyViewed, $file, [
                'version' => $version->version_number,
                'version_id' => $version->id,
                'page' => $page,
            ]);
            $request->session()->put(self::LoggedSessionKey, [...$loggedVersions, $version->id]);
        }

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
