<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\Classification;
use App\Enums\DocumentRequestStatus;
use App\Enums\FolderPurpose;
use App\Enums\RequestItemStatus;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\Folder;
use App\Models\FolderTemplate;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\UnitDivision;
use App\Models\User;

/**
 * Isi dan status ruang unit di permintaan dokumen (US-38, US-46): akar ruang, folder bidang, daftar dokumen, dan kapan ruang
 * serta induknya selesai. Panggil di dalam transaksi.
 */
class RequestRooms
{
    public function __construct(private AuditLogger $auditLogger, private RequestEscalations $escalations) {}

    /**
     * Mengunci induk lalu ruangnya, dengan urutan yang sama seperti saat isi ditambah atau tenggat diubah, sehingga dua orang
     * yang bertindak bersamaan saling menunggu dan bukan deadlock. Kunci ini sebelum mengunci dokumen atau menulis log.
     */
    public function lock(DocumentRequest $documentRequest): DocumentRequest
    {
        $batch = RequestBatch::query()->lockForUpdate()->findOrFail($documentRequest->request_batch_id);

        return DocumentRequest::query()->lockForUpdate()->findOrFail($documentRequest->id)->setRelation('batch', $batch);
    }

    /**
     * Label isi permintaan mengikuti folder 02 penugasan terkait, sehingga isi Rahasia tetap terenkripsi (US-12). Tanpa
     * penugasan, mengikuti label bawaan folder 02.
     */
    public function classificationFor(?Assignment $assignment): Classification
    {
        return $assignment?->standardFolder(FolderPurpose::PermintaanDokumen)?->classification
            ?? FolderTemplate::query()->where('purpose', FolderPurpose::PermintaanDokumen)->sole()->default_classification;
    }

    public function open(RequestBatch $batch, Unit $unit, User $creator): DocumentRequest
    {
        $root = $this->createFolder($unit->name, $this->classificationFor($batch->assignment), $creator);

        $documentRequest = (new DocumentRequest)->forceFill([
            'request_batch_id' => $batch->id,
            'unit_id' => $unit->id,
            'folder_id' => $root->id,
            'status' => DocumentRequestStatus::Terbuka,
            'due_date' => $batch->due_date->toDateString(),
            'created_by' => $creator->id,
        ]);
        $documentRequest->save();
        $root->forceFill(['document_request_id' => $documentRequest->id])->save();
        $documentRequest->setRelation('folder', $root)->setRelation('unit', $unit)->setRelation('batch', $batch);

        return $documentRequest;
    }

    /**
     * Menambah bidang yang belum diminta di ruang ini, masing-masing dengan foldernya.
     *
     * @param  list<int>  $divisionIds
     * @return list<int> id bidang yang benar-benar baru
     */
    public function addDivisions(DocumentRequest $documentRequest, array $divisionIds, User $creator): array
    {
        $addedIds = $documentRequest->divisions()->syncWithoutDetaching($divisionIds)['attached'];

        foreach (UnitDivision::query()->orderBy('id')->findMany($addedIds) as $division) {
            $this->createFolder($division->name, $documentRequest->folder->classification, $creator, [
                'parent_id' => $documentRequest->folder_id,
                'document_request_id' => $documentRequest->id,
                'unit_division_id' => $division->id,
            ]);
        }

        return array_values($addedIds);
    }

    /**
     * @param  list<array{name: string, description: string|null, formats: list<string>, unit_division_id: int}>  $items
     */
    public function addItems(DocumentRequest $documentRequest, array $items): void
    {
        $lastSortOrder = (int) $documentRequest->items()->max('sort_order');

        foreach ($items as $index => $item) {
            (new RequestItem([
                'name' => $item['name'],
                'description' => $item['description'],
                'accepted_extensions' => RequestItem::extensionsForGroups($item['formats']),
            ]))->forceFill([
                'document_request_id' => $documentRequest->id,
                'unit_division_id' => $item['unit_division_id'],
                'is_requested' => true,
                'sort_order' => $lastSortOrder + $index + 1,
                'status' => RequestItemStatus::Menunggu,
            ])->save();
        }
    }

    /**
     * Ruang yang punya daftar dokumen selesai saat semua dokumen di daftar Diterima; unggahan bebas tidak menghalangi.
     * Ruangnya sudah harus dikunci (lock), agar dua dokumen terakhir yang diterima bersamaan menghasilkan satu "Selesai".
     */
    public function completeWhenAllAccepted(DocumentRequest $documentRequest, User $actor): void
    {
        // Locking read supaya status yang baru di-commit transaksi lain ikut terlihat.
        $statuses = $documentRequest->requestedItems()->sharedLock()->get()->pluck('status');

        if ($documentRequest->status === DocumentRequestStatus::Terbuka
            && $statuses->isNotEmpty()
            && $statuses->every(fn (RequestItemStatus $status): bool => $status === RequestItemStatus::Diterima)) {
            $this->complete($documentRequest, $actor);
        }
    }

    public function complete(DocumentRequest $documentRequest, User $actor): void
    {
        $documentRequest->forceFill(['status' => DocumentRequestStatus::Selesai])->save();
        $this->auditLogger->record(AuditAction::DocumentRequestCompleted, $documentRequest, [
            'request' => $documentRequest->batch->name,
            'unit' => $documentRequest->unit->code,
            'item_count' => $documentRequest->requestedItems()->count(),
        ], $actor);

        // Unggahan bebas yang dibuka lagi bisa masih tereskalasi, dan tidak menghalangi selesai.
        $documentRequest->items()->where('status', '!=', RequestItemStatus::Diterima)->get()
            ->each(fn (RequestItem $item) => $this->escalations->resolve($item->setRelation('documentRequest', $documentRequest), $actor));
        $this->escalations->resolve($documentRequest, $actor);

        $this->syncBatchStatus($documentRequest->request_batch_id);
    }

    /**
     * Membuka kembali ruang yang sudah selesai, beserta induknya (US-45, US-46).
     */
    public function reopen(DocumentRequest $documentRequest): void
    {
        $documentRequest->forceFill(['status' => DocumentRequestStatus::Terbuka])->save();
        $this->syncBatchStatus($documentRequest->request_batch_id);
    }

    /**
     * Permintaan selesai saat semua ruang unitnya selesai.
     */
    private function syncBatchStatus(int $batchId): void
    {
        $batch = RequestBatch::query()->lockForUpdate()->findOrFail($batchId);
        $hasOpenRoom = $batch->documentRequests()->where('status', DocumentRequestStatus::Terbuka)->sharedLock()->exists();

        $batch->forceFill(['status' => $hasOpenRoom ? DocumentRequestStatus::Terbuka : DocumentRequestStatus::Selesai])->save();
    }

    /**
     * @param  array<string, int>  $attributes
     */
    private function createFolder(string $name, Classification $classification, User $creator, array $attributes = []): Folder
    {
        $folder = (new Folder)->forceFill([
            'name' => $name,
            'classification' => $classification,
            'is_locked' => false,
            'created_by' => $creator->id,
            ...$attributes,
        ]);
        $folder->save();

        return $folder;
    }
}
