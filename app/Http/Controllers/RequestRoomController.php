<?php

namespace App\Http\Controllers;

use App\Enums\Classification;
use App\Enums\FolderPurpose;
use App\Enums\RequestItemStatus;
use App\Http\Requests\ReviewRequestItemRequest;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\Holiday;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use App\Models\UnitDivision;
use App\Models\User;
use App\Services\FolderFileList;
use App\Services\RequestBatchRows;
use App\Services\RequestProgress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H-17 ruang satu unit: daftar dokumen yang diminta, folder bidang, lalu isi folder (US-39 sampai US-43). Kode penugasan
 * tidak ditampilkan ke unit.
 */
class RequestRoomController extends Controller
{
    public function __construct(private FolderFileList $folderFileList, private RequestProgress $progress, private RequestBatchRows $rows) {}

    public function show(Request $request, RequestBatch $batch, DocumentRequest $documentRequest): Response
    {
        $documentRequest->setRelation('batch', $batch);
        Gate::authorize('view', $documentRequest);

        return $this->render($request->user(), $documentRequest, null);
    }

    public function folder(Request $request, RequestBatch $batch, DocumentRequest $documentRequest, Folder $folder): Response
    {
        $documentRequest->setRelation('batch', $batch);
        $folder->setRelation('documentRequest', $documentRequest);
        Gate::authorize('browse', $folder);
        abort_if($folder->isArchived() || $folder->unit_division_id === null, 404);

        return $this->render($request->user(), $documentRequest, $folder);
    }

    private function render(User $user, DocumentRequest $documentRequest, ?Folder $currentFolder): Response
    {
        $batch = $documentRequest->batch;
        $documentRequest->load(['unit', 'folder', 'divisions']);
        $isTeam = $user->can('viewAsTeam', $documentRequest);
        $isReader = ! $isTeam && $user->can('viewAsReader', $documentRequest);
        $folders = $this->visibleFolders($documentRequest, $user);
        $divisions = $documentRequest->divisions->filter(fn (UnitDivision $division): bool => $isTeam || $isReader
            || Gate::forUser($user)->allows('representDivision', [$documentRequest, $division->id]));
        $itemDivisionIds = $currentFolder === null ? $divisions->modelKeys() : [$currentFolder->unit_division_id];

        return Inertia::render('PermintaanDokumen/Ruang', [
            'batch' => [
                'id' => $batch->id,
                'name' => $batch->nameFor($user),
                'description' => $batch->description,
                'due_date' => $batch->due_date->toDateString(),
                'is_past_due' => $batch->isPastDue(),
                'is_read_only' => $batch->isReadOnly(),
            ],
            'room' => [
                'id' => $documentRequest->id,
                'unit' => $documentRequest->unit->name,
                'status' => $documentRequest->status->value,
                'status_label' => $documentRequest->status->label(),
                'can_complete' => $user->can('complete', $documentRequest),
            ],
            'isUnitView' => $user->isUnitPic(),
            // Daftar unit di permintaan yang sama, untuk berpindah unit tanpa kembali ke halaman permintaannya.
            'rooms' => $user->isUnitPic() ? [] : $this->progress->cards($batch, $user, $this->rows->isTeam($user)),
            'items' => $documentRequest->requestedItems()
                ->whereIn('unit_division_id', $itemDivisionIds)
                ->with(['division', 'file.currentVersion.uploader', 'file.links' => fn ($links) => $links->with(['version', 'folder.template', 'folder.assignment']), 'reviewer', 'evidenceFile'])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->each(fn (RequestItem $item) => $item->setRelation('documentRequest', $documentRequest)
                    ->file?->setRelation('folder', $folders->get($item->file->folder_id) ?? $item->file->folder))
                // Nama berkas dokumen yang diminta sama dengan nama dokumennya, jadi yang Rahasia tidak ditampilkan ke pembaca.
                ->reject(fn (RequestItem $item): bool => $isReader && $item->file !== null && $user->cannot('browse', $item->file))
                ->map(fn (RequestItem $item): array => $this->itemData($item, $user, $isTeam))
                ->values(),
            'folder' => $currentFolder === null ? null : $this->folderData($folders->get($currentFolder->id), $user),
            'breadcrumb' => $currentFolder === null ? [] : $this->breadcrumb($folders, $currentFolder),
            'subfolders' => $folders
                ->filter(fn (Folder $folder): bool => $folder->parent_id === ($currentFolder->id ?? $documentRequest->folder_id))
                ->map(fn (Folder $folder): array => $this->folderData($folder, $user))
                ->values(),
            'files' => $currentFolder === null ? [] : $this->files($folders->get($currentFolder->id), $user, $isTeam),
            // Tujuan pemindahan: folder lain di bidang yang sama (US-42).
            'divisionFolders' => $currentFolder === null ? [] : $folders
                ->where('unit_division_id', $currentFolder->unit_division_id)
                ->map(fn (Folder $folder): array => $folder->only(['id', 'parent_id', 'name']))
                ->values(),
            'uploadRules' => $this->folderFileList->uploadRules(),
            'maxNoteLength' => ReviewRequestItemRequest::MaxNoteLength,
            'today' => now(config('app.business_timezone'))->toDateString(),
            'holidays' => $isTeam ? Holiday::upcomingDescriptions() : [],
        ]);
    }

    /**
     * Semua folder ruang yang belum diarsipkan dan boleh dilihat, dimuat sekali beserta induknya supaya policy tidak
     * menjalankan query per folder.
     *
     * @return Collection<int, Folder>
     */
    private function visibleFolders(DocumentRequest $documentRequest, User $user): Collection
    {
        $folders = $documentRequest->folders()
            ->whereNull('archived_at')
            ->withCount(['files' => fn (Builder $files) => $files
                ->when($user->isRequestReader(), fn (Builder $readable) => $readable->where('classification', '!=', Classification::Rahasia))])
            ->orderBy('name')
            ->get()
            ->keyBy('id');

        foreach ($folders as $folder) {
            $folder->setRelation('documentRequest', $documentRequest);
            $folder->setRelation('parent', $folders->get($folder->parent_id));
        }

        return $folders->filter(fn (Folder $folder): bool => $user->can('browse', $folder));
    }

    /**
     * @return array<string, mixed>
     */
    private function folderData(Folder $folder, User $user): array
    {
        return [
            'id' => $folder->id,
            'name' => $folder->name,
            'classification' => $folder->classification->value,
            'classification_label' => $folder->classification->label(),
            'file_count' => $folder->files_count,
            'can' => [
                'upload' => $user->can('uploadFile', $folder),
                'createSubfolder' => $user->can('createSubfolder', $folder),
                'rename' => $user->can('rename', $folder),
                'move' => $user->can('move', $folder),
                'archive' => $user->can('archive', $folder),
            ],
        ];
    }

    /**
     * @param  Collection<int, Folder>  $folders
     * @return list<array{id: int, name: string}>
     */
    private function breadcrumb(Collection $folders, Folder $currentFolder): array
    {
        $trail = [];

        for ($folder = $folders->get($currentFolder->id); $folder?->unit_division_id !== null; $folder = $folders->get($folder->parent_id)) {
            array_unshift($trail, $folder->only(['id', 'name']));
        }

        return $trail;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function files(Folder $folder, User $user, bool $isTeam): array
    {
        return File::query()
            ->where('folder_id', $folder->id)
            ->with(['currentVersion.uploader', 'requestItem.reviewer'])
            ->orderBy('original_name')
            ->get()
            ->each(fn (File $file) => $file->setRelation('folder', $folder))
            ->filter(fn (File $file): bool => $user->can('browse', $file))
            ->map(fn (File $file): array => [
                'id' => $file->id,
                'name' => $file->original_name,
                'url' => $this->fileUrl($file, $user),
                'classification' => $file->classification->value,
                'classification_label' => $file->classification->label(),
                'size' => $file->currentVersion->size,
                'version_number' => $file->currentVersion->version_number,
                'uploader' => $file->currentVersion->uploader->name,
                'uploaded_at' => $file->currentVersion->created_at->toIso8601String(),
                'scan_status' => $file->currentVersion->scan_status->value,
                'scan_status_label' => $file->currentVersion->scan_status->label(),
                'item' => $file->requestItem === null ? null : $this->reviewData(
                    $file->requestItem->setRelation('documentRequest', $folder->documentRequest)->setRelation('file', $file),
                    $user,
                    $isTeam,
                ),
                'can' => [
                    'tidy' => $user->can('tidy', $file),
                    'delete' => $user->can('delete', $file),
                ],
            ])
            ->values()
            ->all();
    }

    /**
     * Halaman berkasnya: detail berkas, atau pembaca ber-watermark bagi Pengurus Yayasan. Kosong bila berkasnya hanya boleh
     * dilihat namanya, misalnya berkas Office.
     */
    private function fileUrl(File $file, User $user): ?string
    {
        return match (true) {
            $user->can('view', $file) => route('berkas.show', $file),
            $user->can('readShared', $file) => route('dibagikan.baca', $file),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function itemData(RequestItem $item, User $user, bool $isTeam): array
    {
        $file = $item->file;

        return [
            ...$this->reviewData($item, $user, $isTeam),
            'description' => $item->description,
            'division' => $item->division->name,
            'formats' => $item->acceptedFormatLabels(),
            'accept' => implode(',', array_map(fn (string $extension): string => '.'.$extension, $item->accepted_extensions)),
            'is_overdue' => $item->isOverdue(),
            'can_upload' => $user->can('upload', $item),
            'file' => $file === null ? null : [
                'id' => $file->id,
                'name' => $file->original_name,
                'url' => $this->fileUrl($file, $user),
                'version_number' => $file->currentVersion->version_number,
                'uploader' => $file->currentVersion->uploader->name,
                'scan_status' => $file->currentVersion->scan_status->value,
                'scan_status_label' => $file->currentVersion->scan_status->label(),
            ],
            'evidence_link_pending' => $isTeam && $item->isEvidenceLinkPending(),
            'evidence_link' => $isTeam ? $this->evidenceLink($item, $user) : null,
            // Salinan dari sebelum bukti ditautkan.
            'evidence_file' => $isTeam && $item->evidenceFile !== null && $user->can('view', $item->evidenceFile)
                ? ['id' => $item->evidenceFile->id, 'name' => $item->evidenceFile->original_name]
                : null,
        ];
    }

    /**
     * Tautan dokumen ini di 04 Bukti Unit penugasan terkait (US-53).
     *
     * @return array{folder: string, version_number: int, url: string}|null
     */
    private function evidenceLink(RequestItem $item, User $user): ?array
    {
        $assignment = $item->documentRequest->batch->assignment;
        $link = $assignment === null ? null : $item->file?->links->first(fn (FileLink $link): bool => $link->folder->assignment_id === $assignment->id
            && $link->folder->template?->purpose === FolderPurpose::BuktiUnit);

        return $link === null || $user->cannot('view', $assignment) ? null : [
            'folder' => $link->folder->name,
            'version_number' => $link->version->version_number,
            'url' => $this->folderFileList->folderUrl($link->folder),
        ];
    }

    /**
     * Status dan hasil periksa satu dokumen, untuk daftar dokumen dan daftar berkas. Nama pemeriksa hanya untuk tim SPI, dan
     * catatan hanya untuk tim SPI dan unitnya.
     *
     * @return array<string, mixed>
     */
    private function reviewData(RequestItem $item, User $user, bool $isTeam): array
    {
        $version = $item->file?->currentVersion;
        $seesNotes = $isTeam || $user->isUnitPic();

        return [
            'id' => $item->id,
            'name' => $item->name,
            'status' => $item->status->value,
            'status_label' => $item->status->label(),
            'is_locked' => $item->status === RequestItemStatus::Diterima,
            'is_submitted_late' => $item->file !== null && $item->isSubmittedLate(),
            'submitted_at' => $item->submitted_at?->toIso8601String(),
            'correction_due_date' => $item->correction_due_date?->toDateString(),
            'system_note' => $seesNotes ? $item->system_note : null,
            'reviewer_note' => $seesNotes ? $item->reviewer_note : null,
            'reviewer' => $isTeam ? $item->reviewer?->name : null,
            'reviewed_at' => $item->reviewed_at?->toIso8601String(),
            'version_id' => $version?->id,
            'can_review' => $user->can('review', $item),
            'can_reopen' => $user->can('reopen', $item),
            'review_waits_for_scan' => $version !== null && ! $version->hasPassedScan(),
        ];
    }
}
