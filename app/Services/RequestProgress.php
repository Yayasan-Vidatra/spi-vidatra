<?php

namespace App\Services;

use App\Enums\Classification;
use App\Enums\DocumentRequestStatus;
use App\Enums\RequestItemStatus;
use App\Models\DocumentRequest;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Kemajuan permintaan dokumen per ruang unit untuk H-15, H-17, dan dasbor (US-39). PIC hanya menghitung bidangnya sendiri.
 */
class RequestProgress
{
    /**
     * @param  Collection<int, DocumentRequest>  $documentRequests  butuh relasi batch dan items (lihat itemsFor)
     * @return array{requested: int, accepted: int, needs_fix: int, overdue: int, not_uploaded: int, awaiting_review: int, uploaded: int, extra_awaiting_review: int}
     */
    public function of(Collection $documentRequests): array
    {
        $items = $documentRequests->flatMap(fn (DocumentRequest $documentRequest): Collection => $documentRequest->items
            ->each->setRelation('documentRequest', $documentRequest));
        $requested = $items->where('is_requested', true);

        return [
            'requested' => $requested->count(),
            'accepted' => $requested->where('status', RequestItemStatus::Diterima)->count(),
            'needs_fix' => $items->where('status', RequestItemStatus::PerluPerbaikan)->count(),
            'overdue' => $items->filter->isOverdue()->count(),
            'not_uploaded' => $requested->where('status', RequestItemStatus::Menunggu)->count(),
            'awaiting_review' => $items->where('status', RequestItemStatus::Diunggah)->count(),
            'uploaded' => $items->where('status', '!=', RequestItemStatus::Menunggu)->count(),
            // Bagian dari awaiting_review yang diunggah unit di luar daftar dokumen.
            'extra_awaiting_review' => $items->where('is_requested', false)->where('status', RequestItemStatus::Diunggah)->count(),
        ];
    }

    /**
     * Relasi items untuk of(): di luar berkas di Tempat Sampah, untuk PIC hanya bidangnya, dan untuk Pengurus Yayasan tanpa
     * yang berkasnya Rahasia.
     *
     * @return array{items: callable(Builder<RequestItem>): mixed}
     */
    public function itemsFor(User $user): array
    {
        return ['items' => fn ($items) => $items
            ->current()
            ->when($user->isUnitPic() && ! $user->representsWholeUnit(), fn (Builder $own) => $own
                ->whereIn('unit_division_id', $user->divisions->modelKeys()))
            ->when($user->isRequestReader(), fn (Builder $readable) => $readable
                ->whereDoesntHave('file', fn (Builder $files) => $files->where('classification', Classification::Rahasia)))];
    }

    /**
     * @param  Collection<int, DocumentRequest>  $documentRequests
     */
    public function completedCount(Collection $documentRequests): int
    {
        return $documentRequests->where('status', DocumentRequestStatus::Selesai)->count();
    }

    /**
     * Kartu semua unit di satu permintaan yang boleh dilihat pengguna, untuk daftar unit di H-17.
     *
     * @return list<array<string, mixed>>
     */
    public function cards(RequestBatch $batch, User $user, bool $isTeam): array
    {
        return $batch->documentRequests()
            ->unless($isTeam, fn (Builder $visible) => $visible->visibleTo($user))
            ->orderBy('unit_id')
            ->with(['unit', 'divisions', 'folder', ...$this->itemsFor($user)])
            ->get()
            ->each(fn (DocumentRequest $documentRequest) => $documentRequest->setRelation('batch', $batch))
            ->map(fn (DocumentRequest $documentRequest): array => $this->card($documentRequest, $user))
            ->all();
    }

    /**
     * Satu kartu unit di H-17. Ruang Rahasia yang tidak boleh dibuka auditor hanya menampilkan jumlahnya.
     *
     * @return array<string, mixed>
     */
    public function card(DocumentRequest $documentRequest, User $user): array
    {
        return [
            'id' => $documentRequest->id,
            'unit' => $documentRequest->unit->name,
            'status' => $documentRequest->status->value,
            'status_label' => $documentRequest->status->label(),
            'divisions' => $documentRequest->divisions->pluck('name')->all(),
            'has_handler' => $documentRequest->handlers()->isNotEmpty(),
            'progress' => $this->of(collect([$documentRequest])),
            'url' => Gate::forUser($user)->allows('view', $documentRequest)
                ? route('permintaan-dokumen.ruang.show', [$documentRequest->request_batch_id, $documentRequest])
                : null,
        ];
    }
}
