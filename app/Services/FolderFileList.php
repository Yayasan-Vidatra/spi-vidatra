<?php

namespace App\Services;

use App\Models\File;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\User;

/**
 * Data daftar berkas per folder untuk H-05 dan halaman folder umum (US-09).
 */
class FolderFileList
{
    public function __construct(private ShareList $shareList) {}

    /**
     * The folder must already carry its parent chain (and assignment) so the policy can check Rahasia
     * without extra queries.
     *
     * @return array{id: int, name: string, is_locked: bool, can: array{upload: bool, link: bool}, sharing: array<string, mixed>|null, files: list<array<string, mixed>>, links: list<array<string, mixed>>}
     */
    public function forFolder(Folder $folder, User $user): array
    {
        $files = File::query()
            ->where('folder_id', $folder->id)
            ->with(['currentVersion.uploader', 'versions:id,file_id,is_encrypted', ...File::EvidenceSourceRelations])
            ->orderBy('original_name')
            ->get()
            ->each(fn (File $file) => $file->setRelation('folder', $folder))
            ->filter(fn (File $file): bool => $user->can('view', $file));

        return [
            'id' => $folder->id,
            'name' => $folder->name,
            'is_locked' => $folder->is_locked || $folder->isArchived(),
            'can' => [
                'upload' => $user->can('uploadFile', $folder),
                'link' => $user->can('create', [FileLink::class, $folder]),
            ],
            'links' => $this->links($folder, $user),
            'sharing' => $this->shareList->forShareable($folder, $user),
            'files' => $files->map(fn (File $file): array => [
                'id' => $file->id,
                'name' => $file->original_name,
                'classification' => $file->classification->value,
                'classification_label' => $file->classification->label(),
                'version_number' => $file->currentVersion->version_number,
                'size' => $file->currentVersion->size,
                'scan_status' => $file->currentVersion->scan_status->value,
                'scan_status_label' => $file->currentVersion->scan_status->label(),
                'uploader' => $file->currentVersion->uploader->name,
                'uploaded_at' => $file->currentVersion->created_at->toIso8601String(),
                'provenance' => $file->evidenceSource?->evidenceProvenance(),
                'encryption_status' => $file->encryptionSyncStatus()?->value,
                'encryption_status_label' => $file->encryptionSyncStatus()?->label(),
                'can' => ['delete' => $user->can('delete', $file)],
            ])->values()->all(),
        ];
    }

    /**
     * Tautan bukti di folder penugasan (US-51, US-52). Yang dokumen aslinya tidak boleh dibuka pengguna tetap terlihat ada,
     * tanpa nama, unit, atau bidangnya; penerima share tidak melihat tautan sama sekali.
     *
     * @return list<array<string, mixed>>
     */
    private function links(Folder $folder, User $user): array
    {
        if ($user->cannot('viewAny', [FileLink::class, $folder])) {
            return [];
        }

        $links = FileLink::query()
            ->where('folder_id', $folder->id)
            ->with([
                'creator',
                'version',
                'file.folder.parent.parent',
                'file.folder.documentRequest' => fn ($rooms) => $rooms->with(['unit', 'folder', 'batch.assignment.members']),
                'file.requestItem' => fn ($items) => $items->with(['division', 'acceptedVersion']),
            ])
            ->orderBy('id')
            ->get()
            ->each(fn (FileLink $link) => $link->setRelation('folder', $folder));
        $linkedVersionIds = $links->pluck('file_version_id');

        return $links
            ->map(function (FileLink $link) use ($user, $linkedVersionIds): array {
                if ($user->cannot('view', $link)) {
                    return ['id' => $link->id, 'is_accessible' => false];
                }

                $newerVersion = $link->newerAcceptedVersion();

                return [
                    'id' => $link->id,
                    'is_accessible' => true,
                    'name' => $link->file->requestItem->name,
                    'extension' => pathinfo($link->file->original_name, PATHINFO_EXTENSION),
                    'unit' => $link->file->folder->documentRequest->unit->name,
                    'division' => $link->file->requestItem->division->name,
                    'classification' => $link->file->classification->value,
                    'classification_label' => $link->file->classification->label(),
                    'version_number' => $link->version->version_number,
                    'size' => $link->version->size,
                    'linked_by' => $link->creator->name,
                    'linked_at' => $link->created_at->toIso8601String(),
                    'url' => route('berkas.show', ['file' => $link->file_id, 'versi' => $link->file_version_id, 'tautan' => $link->id]),
                    'is_reopened' => $link->isDocumentReopened(),
                    // Tidak ditawarkan bila versi barunya sudah ditautkan di folder yang sama.
                    'newer_version_number' => $newerVersion === null || $linkedVersionIds->contains($newerVersion->id) ? null : $newerVersion->version_number,
                    'can' => [
                        'update' => $user->can('update', $link),
                        'remove' => $user->can('delete', $link),
                    ],
                ];
            })
            // Yang tidak bisa dibuka di akhir, sehingga daftarnya tetap terbaca.
            ->sortBy([['is_accessible', 'desc'], ['unit', 'asc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * @return array{max_size_mb: int, max_files: int, allowed_extensions: list<string>}
     */
    public function uploadRules(): array
    {
        return [
            'max_size_mb' => app(UploadRules::class)->maxSizeMb(),
            'max_files' => config('berkas.max_files_per_upload'),
            'allowed_extensions' => app(UploadRules::class)->allowedExtensions(),
        ];
    }

    /**
     * The page where the folder's files are listed.
     */
    public function folderUrl(Folder $folder): string
    {
        return match (true) {
            $folder->isRequestFolder() && $folder->parent_id !== null => route('permintaan-dokumen.ruang.folder.show', [$folder->documentRequest->request_batch_id, $folder->document_request_id, $folder]),
            $folder->isRequestFolder() => route('permintaan-dokumen.ruang.show', [$folder->documentRequest->request_batch_id, $folder->document_request_id]),
            $folder->isGeneral() => route('folder-umum.index', ['folder' => $folder->id]),
            default => route('penugasan.show', ['assignment' => $folder->assignment_id, 'folder' => $folder->id]),
        };
    }
}
