<?php

namespace App\Services;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Halaman galat berbahasa Indonesia tanpa detail teknis (Rancangan r2 6.5, Langkah 6a). Aplikasi memakai halaman Inertia
 * Galat; panel Filament, Livewire, dan permintaan yang gagal dirender Inertia memakai view Blade resources/views/errors;
 * respons JSON hanya berisi pesan umum. Pesan bawaan seperti "This action is unauthorized." tidak pernah tampil.
 * 500 dan 503 dibiarkan apa adanya saat APP_DEBUG=true agar halaman debug lokal tetap ada.
 */
class ErrorPages
{
    /**
     * @var array<int, array{title: string, description: string}>
     */
    public const array Messages = [
        403 => ['title' => 'Akses ditolak', 'description' => 'Anda tidak memiliki izin untuk membuka halaman ini. Bila menurut Anda ini keliru, hubungi Kepala SPI atau Super Admin.'],
        404 => ['title' => 'Halaman tidak ditemukan', 'description' => 'Halaman yang Anda cari tidak ada atau sudah dipindahkan. Periksa alamatnya, atau kembali ke beranda.'],
        419 => ['title' => 'Sesi berakhir', 'description' => 'Halaman ini terlalu lama dibuka sehingga sesinya berakhir. Muat ulang halaman, atau masuk lagi bila diminta.'],
        429 => ['title' => 'Terlalu banyak permintaan', 'description' => 'Anda mengirim terlalu banyak permintaan dalam waktu singkat. Tunggu sebentar, lalu coba lagi.'],
        500 => ['title' => 'Terjadi kesalahan', 'description' => 'Terjadi kesalahan di server. Coba lagi beberapa saat lagi; bila masih terjadi, hubungi Super Admin.'],
        503 => ['title' => 'Sedang dalam pemeliharaan', 'description' => 'Aplikasi sedang diperbarui dan akan kembali sebentar lagi.'],
    ];

    public function respond(Response $response, Request $request): Response
    {
        $status = $response->getStatusCode();

        if (! isset(self::Messages[$status]) || ($status >= 500 && config('app.debug'))) {
            return $response;
        }

        if ($response instanceof JsonResponse) {
            return $response->setData(['message' => self::Messages[$status]['description']]);
        }

        if ($request->is('panel', 'panel/*') || str_starts_with($request->path(), 'livewire')) {
            return $response;
        }

        try {
            $page = Inertia::render('Galat', ['status' => $status, ...self::Messages[$status], 'activeRole' => $this->activeRole($status, $request)])->toResponse($request)->setStatusCode($status);
        } catch (Throwable) {
            // Misalnya manifest Vite belum ada saat deploy: view Blade tetap tampil.
            return $response;
        }

        if ($response->headers->has('Retry-After')) {
            $page->headers->set('Retry-After', $response->headers->get('Retry-After'));
        }

        return $page;
    }

    /**
     * Peran yang sedang dipakai pemegang dua peran, untuk saran mengganti peran di 403 dan 404. Galat dari router terjadi
     * sebelum sesi dibaca, jadi tanpa saran.
     */
    private function activeRole(int $status, Request $request): ?string
    {
        $user = in_array($status, [403, 404], true) && $request->hasSession() ? $request->user() : null;

        return $user !== null && $user->holdsMultipleRoles() ? $user->activeRoleName() : null;
    }
}
