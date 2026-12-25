<?php

namespace App\Http\Controllers;

use App\Actions\LinkDocuments;
use App\Actions\UpdateFileLink;
use App\Enums\AuditAction;
use App\Enums\RequestItemStatus;
use App\Http\Requests\FileLinkCandidatesRequest;
use App\Http\Requests\StoreFileLinksRequest;
use App\Models\Assignment;
use App\Models\File;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tautkan dokumen unit ke folder penugasan (US-51, US-52): pilih dokumen, perbarui ke versi Diterima yang lebih baru, dan
 * lepas tautan.
 */
class FileLinkController extends Controller
{
    private const int PerPage = 50;

    public function create(FileLinkCandidatesRequest $request, Assignment $assignment, Folder $folder): Response
    {
        $user = $request->user();
        $filters = $request->filters();
        $linkedVersionIds = $folder->fileLinks()->pluck('file_version_id');

        $items = RequestItem::query()
            ->select('request_items.*')
            ->join('document_requests', 'document_requests.id', '=', 'request_items.document_request_id')
            ->join('request_batches', 'request_batches.id', '=', 'document_requests.request_batch_id')
            ->where('request_items.status', RequestItemStatus::Diterima)
            // Hanya yang boleh dibuka pengguna, dengan aturan yang sama seperti FilePolicy::view.
            ->whereIn('request_items.file_id', File::query()->visibleTo($user)->select('files.id'))
            ->when($filters['q'], fn (Builder $query, string $term) => $query->where(fn (Builder $matches) => $matches
                ->whereLike('request_items.name', '%'.addcslashes($term, '\\%_').'%')
                ->orWhereLike('request_batches.name', '%'.addcslashes($term, '\\%_').'%')))
            ->when($filters['unit'], fn (Builder $query, int $unitId) => $query->where('document_requests.unit_id', $unitId))
            // Dokumen dari permintaan penugasan ini lebih dulu, lalu yang terakhir diterima.
            ->orderByRaw('request_batches.assignment_id <=> ? desc', [$assignment->id])
            ->orderByDesc('request_items.reviewed_at')
            ->orderByDesc('request_items.id')
            ->with(['division', 'acceptedVersion', 'documentRequest.unit', 'documentRequest.batch'])
            ->paginate(self::PerPage)
            ->withQueryString();

        return Inertia::render('Penugasan/Tautkan', [
            'assignment' => $assignment->only(['id', 'code']),
            'folder' => $folder->only(['id', 'name']),
            'items' => $items->through(fn (RequestItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'unit' => $item->documentRequest->unit->name,
                'division' => $item->division->name,
                'request' => $item->documentRequest->batch->name,
                'version_number' => $item->acceptedVersion->version_number,
                'accepted_at' => $item->reviewed_at->toIso8601String(),
                'is_linked' => $linkedVersionIds->contains($item->accepted_version_id),
            ]),
            'units' => Unit::query()->orderBy('id')->get(['id', 'name']),
            'filters' => $filters,
            'maxItems' => StoreFileLinksRequest::MaxItems,
        ]);
    }

    public function store(StoreFileLinksRequest $request, Assignment $assignment, Folder $folder, LinkDocuments $linkDocuments): RedirectResponse
    {
        $itemIds = $request->itemIds();
        $created = $linkDocuments->handle($request->user(), $folder, $itemIds);
        $skipped = count($itemIds) - $created;

        Inertia::flash('success', "{$created} dokumen unit ditambahkan ke {$folder->name}.".($skipped > 0 ? " {$skipped} lainnya sudah ada di folder itu." : ''));

        return $this->toFolder($assignment, $folder->id);
    }

    public function update(Request $request, Assignment $assignment, FileLink $fileLink, UpdateFileLink $updateFileLink): RedirectResponse
    {
        // Yang sudah tidak punya versi lebih baru ditolak dengan pesan oleh UpdateFileLink, bukan 403.
        Gate::authorize('delete', $fileLink);

        $link = $updateFileLink->handle($request->user(), $fileLink);

        Inertia::flash('success', "\"{$link->file->requestItem->name}\" di folder ini sekarang memakai versi {$link->version->version_number}.");

        return $this->toFolder($assignment, $link->folder_id);
    }

    public function destroy(Request $request, Assignment $assignment, FileLink $fileLink, AuditLogger $auditLogger): RedirectResponse
    {
        Gate::authorize('delete', $fileLink);

        DB::transaction(function () use ($request, $fileLink, $auditLogger): void {
            $locked = FileLink::query()->lockForUpdate()->findOrFail($fileLink->id);
            Gate::authorize('delete', $locked);
            $auditLogger->record(AuditAction::FileLinkRemoved, $locked, $locked->auditProperties(), $request->user());
            $locked->delete();
        });

        Inertia::flash('success', "\"{$fileLink->file->requestItem->name}\" dilepas dari folder ini. Dokumen aslinya tetap ada di Permintaan Dokumen.");

        return $this->toFolder($assignment, $fileLink->folder_id);
    }

    private function toFolder(Assignment $assignment, int $folderId): RedirectResponse
    {
        return redirect()->route('penugasan.show', ['assignment' => $assignment, 'folder' => $folderId]);
    }
}
