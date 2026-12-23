<?php

namespace App\Http\Controllers;

use App\Actions\RestoreTrashedFile;
use App\Actions\SubmitApprovalRequest;
use App\Enums\ApprovalType;
use App\Http\Requests\PurgeFileRequest;
use App\Models\ApprovalRequest;
use App\Models\File;
use App\Services\FolderFileList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H-14 Tempat Sampah (US-13). Dewan Pengawas dan Kepala SPI melihat semua berkas terhapus dan memulihkannya;
 * hanya Dewan Pengawas yang menghapus permanen, setelah 30 hari di Tempat Sampah. Auditor SPI hanya melihat berkas terhapus dari penugasannya,
 * dengan aturan Rahasia yang sama.
 */
class TrashController extends Controller
{
    private const int PerPage = 25;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', File::class);

        $user = $request->user();
        $retentionDays = config('berkas.trash_retention_days');

        $files = File::onlyTrashed()
            ->visibleTo($user)
            ->unless($user->seesAllAssignments(), fn (Builder $query) => $query
                ->whereDoesntHave('folder', fn (Builder $folders) => $folders->general()))
            ->with(['folder.assignment', 'folder.documentRequest.batch.assignment', 'deleter', 'currentVersion'])
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->paginate(self::PerPage);

        return Inertia::render('TempatSampah/Index', [
            'files' => $files->through(fn (File $file): array => [
                'id' => $file->id,
                'name' => $file->original_name,
                'classification' => $file->classification->value,
                'classification_label' => $file->classification->label(),
                'folder' => $file->folder->name,
                'assignment_code' => $file->folder->relatedAssignment()?->code,
                'version_number' => $file->currentVersion?->version_number,
                'deleted_by' => $file->deleter?->name,
                'deleted_at' => $file->deleted_at->toIso8601String(),
                'ready_for_purge_at' => $file->readyForPurgeAt()->toIso8601String(),
                'is_ready_for_purge' => $file->isReadyForPurge(),
                'is_in_closed_assignment' => (bool) $file->folder->relatedAssignment()?->isClosed(),
                'can' => [
                    'restore' => $user->can('restore', $file),
                    'forceDelete' => $user->can('forceDelete', $file),
                    'purgeRequestPending' => ApprovalRequest::isPendingFor(ApprovalType::HapusPermanen, $file),
                ],
            ]),
            'retentionDays' => $retentionDays,
        ]);
    }

    public function restore(File $file, RestoreTrashedFile $restoreTrashedFile, FolderFileList $folderFileList): RedirectResponse
    {
        abort_unless($file->trashed(), 404);
        Gate::authorize('restore', $file);

        $restored = $restoreTrashedFile->handle($file);

        Inertia::flash('success', $restored->original_name === $file->original_name
            ? "Berkas {$restored->original_name} dipulihkan."
            : "Sudah ada berkas bernama {$file->original_name}, jadi berkas dipulihkan sebagai {$restored->original_name}.");

        return redirect()->to($folderFileList->folderUrl($restored->folder));
    }

    /**
     * Mengajukan hapus permanen dengan alasan wajib; berkas baru dihapus setelah disetujui Dewan Pengawas selain pengaju
     * di H-09 (F-12 r2, Langkah 4a).
     */
    public function destroy(PurgeFileRequest $request, File $file, SubmitApprovalRequest $submitApprovalRequest): RedirectResponse
    {
        $submitApprovalRequest->handle($request->user(), ApprovalType::HapusPermanen, $file, $request->validated('reason'));

        Inertia::flash('success', "Pengajuan hapus permanen {$file->original_name} dikirim ke Dewan Pengawas.");

        return redirect()->route('tempat-sampah.index');
    }
}
