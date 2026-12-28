<?php

namespace App\Http\Controllers;

use App\Actions\StoreFileUpload;
use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Http\Requests\StoreFileRequest;
use App\Http\Requests\UpdateFileRequest;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\FileLink;
use App\Models\FileVersion;
use App\Models\Folder;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Encryption\ConfidentialFileEncryption;
use App\Services\FolderFileList;
use App\Services\RequestItemFiles;
use App\Services\ShareList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Unggah berkas (US-09), H-06 Detail Berkas (US-10, US-11), dan ubah label berkas (US-07).
 */
class FileController extends Controller
{
    private const int AccessHistoryLimit = 100;

    public function __construct(private FolderFileList $folderFileList, private ShareList $shareList) {}

    public function store(StoreFileRequest $request, Folder $folder, StoreFileUpload $storeFileUpload): RedirectResponse
    {
        foreach ($request->uploads() as $upload) {
            $storeFileUpload->handle($request->user(), $folder, $upload);
        }

        return redirect()->to($this->folderFileList->folderUrl($folder));
    }

    public function show(Request $request, File $file): Response
    {
        Gate::authorize('view', $file);

        $user = $request->user();
        $folder = $file->folder;
        $file->loadMissing(File::EvidenceSourceRelations);
        $versions = $file->versions()->with(['uploader', 'restoredFrom'])->orderByDesc('version_number')->get();
        // Tautan bukti membuka versi yang dipilih, bukan yang terkini (US-52).
        $shownVersion = $versions->firstWhere('id', $request->integer('versi')) ?? $versions->firstWhere('id', $file->current_version_id);
        $link = $this->linkOpenedFrom($request, $file);

        return Inertia::render('Berkas/Show', [
            'file' => [
                'id' => $file->id,
                'name' => $file->original_name,
                'classification' => $file->classification->value,
                'classification_label' => $file->classification->label(),
                'folder_path' => $this->folderPath($folder),
                'folder_url' => $this->folderFileList->folderUrl($link->folder ?? $folder),
                // Kode penugasan tidak ditampilkan ke unit.
                'assignment_code' => $user->can('viewAny', File::class) ? $folder->relatedAssignment()?->code : null,
                'is_locked' => $folder->is_locked || $folder->isArchived(),
                'provenance' => $file->evidenceSource?->evidenceProvenance(),
            ],
            'shownVersionId' => $shownVersion?->id,
            'linkedFrom' => $link === null ? null : "{$link->folder->assignment->code} / {$link->folder->name}",
            'preview' => $shownVersion !== null && $user->can('preview', [$file, $shownVersion])
                ? [
                    'url' => route('berkas.versi.pratinjau', [$file, $shownVersion]),
                    'type' => $shownVersion->mime_type === 'application/pdf' ? 'pdf' : 'image',
                ]
                : null,
            'versions' => $versions->map(fn (FileVersion $version): array => [
                'id' => $version->id,
                'number' => $version->version_number,
                'is_current' => $version->id === $file->current_version_id,
                'size' => $version->size,
                'mime_type' => $version->mime_type,
                'sha256' => $version->sha256,
                'is_encrypted' => $version->is_encrypted,
                'encryption_status' => $file->encryptionSyncStatusOf($version)?->value,
                'encryption_status_label' => $file->encryptionSyncStatusOf($version)?->label(),
                'scan_status' => $version->scan_status->value,
                'scan_status_label' => $version->scan_status->label(),
                'uploader' => $version->uploader->name,
                'uploaded_at' => $version->created_at->toIso8601String(),
                'restored_from' => $version->restoredFrom?->version_number,
                'download_url' => $user->can('download', [$file, $version]) ? route('berkas.versi.unduh', [$file, $version]) : null,
                'can' => ['restore' => $user->can('restoreVersion', [$file, $version])],
            ])->values(),
            'allowedLabels' => collect(Classification::cases())
                ->filter(fn (Classification $label): bool => $user->can('changeLabel', [$file, $label]))
                ->map(fn (Classification $label): array => ['value' => $label->value, 'label' => $label->label()])
                ->values(),
            'accessHistory' => $user->can('viewAccessHistory', $file) ? $this->accessHistory($file) : null,
            'sharing' => $this->shareList->forShareable($file, $user),
            'can' => [
                'changeLabel' => $user->can('changeLabel', $file),
                'delete' => $user->can('delete', $file),
                'requestDeletion' => $user->can('requestDeletion', $file),
            ],
            'deletionRequestPending' => ApprovalRequest::isPendingFor(ApprovalType::HapusBerkas, $file),
        ]);
    }

    public function update(UpdateFileRequest $request, File $file, AuditLogger $auditLogger, ConfidentialFileEncryption $encryption): RedirectResponse
    {
        $classification = $request->enum('classification', Classification::class);

        if ($file->classification !== $classification) {
            Gate::authorize('changeLabel', [$file, $classification]);

            $wasEncrypted = $file->requiresEncryption();
            $willBeEncrypted = $classification === Classification::Rahasia || $file->folder->isWithinConfidential();
            $encryption->ensureKeyForFileChange($file, $willBeEncrypted, 'classification');

            DB::transaction(function () use ($file, $classification, $auditLogger, $encryption, $wasEncrypted, $willBeEncrypted): void {
                $oldClassification = $file->classification;
                $file->forceFill(['classification' => $classification])->save();

                $auditLogger->record(AuditAction::FileLabelChanged, $file, [
                    'from' => $oldClassification->value,
                    'to' => $classification->value,
                ]);

                // Semua versi dienkripsi atau didekripsi ulang di antrean (US-12).
                if ($wasEncrypted !== $willBeEncrypted) {
                    $encryption->syncFile($file);
                }
            });

            Inertia::flash('success', "Label berkas diubah menjadi {$classification->label()}.");
        }

        return redirect()->route('berkas.show', $file);
    }

    /**
     * Memindah berkas ke Tempat Sampah selama 30 hari (US-13).
     */
    public function destroy(Request $request, File $file, AuditLogger $auditLogger, RequestItemFiles $requestItemFiles): RedirectResponse
    {
        Gate::authorize('delete', $file);

        DB::transaction(function () use ($request, $file, $auditLogger, $requestItemFiles): void {
            $requestItemFiles->recordTrashed($file);
            $file->forceFill(['deleted_by' => $request->user()->id])->save();
            $file->delete();

            $auditLogger->record(AuditAction::FileDeleted, $file, [
                'name' => $file->original_name,
                'folder_id' => $file->folder_id,
            ]);
        });

        Inertia::flash('success', "Berkas {$file->original_name} dipindah ke Tempat Sampah. ".($file->folder->isRequestFolder() ? 'Kepala SPI' : 'Kepala SPI atau Dewan Pengawas').' bisa memulihkannya.');

        return redirect()->to($this->folderFileList->folderUrl($file->folder));
    }

    /**
     * Tautan bukti yang dipakai untuk membuka halaman ini, bila pengguna boleh melihatnya.
     */
    private function linkOpenedFrom(Request $request, File $file): ?FileLink
    {
        $link = $request->filled('tautan') ? $file->links()->with('folder.assignment')->find($request->integer('tautan')) : null;

        return $link !== null && $request->user()->can('view', $link) ? $link : null;
    }

    private function folderPath(Folder $folder): string
    {
        $names = [];

        for ($current = $folder; $current !== null; $current = $current->parent) {
            array_unshift($names, $current->name);
        }

        return implode(' / ', $folder->isRequestFolder() ? [$folder->documentRequest->batch->unitFacingName(), ...$names] : $names);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function accessHistory(File $file): array
    {
        return AuditLog::query()
            ->where('subject_type', $file->getMorphClass())
            ->where('subject_id', $file->id)
            ->with('user')
            ->orderByDesc('id')
            ->limit(self::AccessHistoryLimit)
            ->get()
            ->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'action' => $log->action->value,
                'action_label' => $log->action->label(),
                'user' => $log->user instanceof User ? $log->user->name : 'Sistem',
                'version' => $log->properties['version'] ?? null,
                'ip_address' => $log->ip_address,
                'occurred_at' => $log->occurred_at->toIso8601String(),
            ])
            ->all();
    }
}
