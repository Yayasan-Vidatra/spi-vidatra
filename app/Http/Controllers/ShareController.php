<?php

namespace App\Http\Controllers;

use App\Actions\CreateShare;
use App\Enums\AuditAction;
use App\Enums\ShareStatus;
use App\Http\Requests\StoreShareRequest;
use App\Models\File;
use App\Models\Folder;
use App\Models\Share;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Membagikan folder atau berkas dengan tanggal kedaluwarsa dan mencabutnya (US-19, UC-09).
 */
class ShareController extends Controller
{
    /**
     * Folder dan berkas dibagikan lewat rute masing-masing; parameternya hanya untuk route model binding.
     */
    public function storeForFolder(StoreShareRequest $request, Folder $folder, CreateShare $createShare): RedirectResponse
    {
        return $this->store($request, $createShare);
    }

    public function storeForFile(StoreShareRequest $request, File $file, CreateShare $createShare): RedirectResponse
    {
        return $this->store($request, $createShare);
    }

    private function store(StoreShareRequest $request, CreateShare $createShare): RedirectResponse
    {
        $share = $createShare->handle($request->user(), $request->newShare());

        Inertia::flash('success', $share->status === ShareStatus::Menunggu
            ? 'Isi Rahasia dibagikan ke luar tim SPI, jadi menunggu persetujuan Dewan Pengawas. Penerima mendapat akses setelah disetujui.'
            : "Dibagikan kepada {$share->recipientLabel()} sampai {$share->expires_on->format('d-m-Y')}.");

        return back();
    }

    public function destroy(Request $request, Share $share, AuditLogger $auditLogger): RedirectResponse
    {
        Gate::authorize('revoke', $share);

        $wasPending = $share->status === ShareStatus::Menunggu;

        DB::transaction(function () use ($request, $share, $auditLogger, $wasPending): void {
            $share->end(ShareStatus::Dicabut, $request->user());

            $auditLogger->record($wasPending ? AuditAction::ShareCancelled : AuditAction::ShareRevoked, $share, $share->auditProperties());
        });

        Inertia::flash('success', $wasPending
            ? "Pengajuan berbagi kepada {$share->recipientLabel()} dibatalkan."
            : "Akses {$share->recipientLabel()} dicabut.");

        return back();
    }
}
