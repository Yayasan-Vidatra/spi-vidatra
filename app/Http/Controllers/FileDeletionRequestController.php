<?php

namespace App\Http\Controllers;

use App\Actions\SubmitApprovalRequest;
use App\Enums\ApprovalType;
use App\Http\Requests\FileDeletionRequest;
use App\Models\File;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Pengajuan hapus berkas milik orang lain (Langkah 4a): berkas baru dipindah ke Tempat Sampah setelah disetujui Dewan
 * Pengawas di H-09.
 */
class FileDeletionRequestController extends Controller
{
    public function store(FileDeletionRequest $request, File $file, SubmitApprovalRequest $submitApprovalRequest): RedirectResponse
    {
        $submitApprovalRequest->handle($request->user(), ApprovalType::HapusBerkas, $file, $request->validated('reason'));

        Inertia::flash('success', "Pengajuan hapus {$file->original_name} dikirim ke Dewan Pengawas. Berkas tetap ada sampai disetujui.");

        return redirect()->route('berkas.show', $file);
    }
}
