<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\RequestBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Baris daftar permintaan dokumen dengan kemajuannya. Satu sumber untuk H-15 dan untuk tab Permintaan serta folder 02 di H-05
 * (US-50), sehingga keduanya selalu menampilkan data yang sama.
 */
class RequestBatchRows
{
    public function __construct(private RequestProgress $progress) {}

    /**
     * @param  Builder<RequestBatch>  $query
     * @return Collection<int, array<string, mixed>>
     */
    public function of(Builder $query, User $user): Collection
    {
        $isTeam = $this->isTeam($user);

        return $query
            ->visibleTo($user)
            ->with([
                'assignment',
                'documentRequests' => fn ($rooms) => $rooms
                    ->unless($isTeam, fn (Builder $visible) => $visible->visibleTo($user))
                    ->with($this->progress->itemsFor($user)),
            ])
            ->get()
            ->map(fn (RequestBatch $batch): array => $this->row($batch, $user))
            ->toBase();
    }

    /**
     * Semua permintaan yang terkait satu penugasan: yang masih terbuka lebih dulu, lalu menurut tenggat.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function forAssignment(Assignment $assignment, User $user): Collection
    {
        return $this->of(
            RequestBatch::query()->where('assignment_id', $assignment->id)->orderByDesc('status')->orderBy('due_date')->orderByDesc('id'),
            $user,
        );
    }

    /**
     * Tim SPI dan Dewan Pengawas melihat semua ruang unit, termasuk jumlah di ruang Rahasia yang tidak bisa mereka buka.
     */
    public function isTeam(User $user): bool
    {
        return $user->isSpiTeamMember() || $user->seesAllAssignments();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(RequestBatch $batch, User $user): array
    {
        $isUnitView = $user->isUnitPic();
        $rooms = $batch->documentRequests->each->setRelation('batch', $batch);
        $status = ($isUnitView ? $rooms->first() : $batch)->status;

        return [
            'id' => $batch->id,
            'name' => $batch->nameFor($user),
            'due_date' => $batch->due_date->toDateString(),
            'is_past_due' => $batch->isPastDue(),
            'status' => $status->value,
            'status_label' => $status->label(),
            'assignment_code' => $isUnitView ? null : $batch->assignment?->code,
            'unit_count' => $rooms->count(),
            'completed_unit_count' => $this->progress->completedCount($rooms),
            'progress' => $this->progress->of($rooms),
            'url' => route('permintaan-dokumen.show', $batch),
        ];
    }
}
