<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\DocumentRequestStatus;
use App\Models\DocumentRequest;
use App\Models\RequestBatch;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\DocumentRequestReceived;
use App\Services\AuditLogger;
use App\Services\RequestRooms;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Membuat satu permintaan dokumen untuk satu atau banyak unit (US-38): satu ruang per unit, satu folder per bidang, dan
 * daftar dokumennya, dalam satu transaksi. Pemegang bidang yang diminta dan kepala unit diberi tahu setelah commit.
 */
class CreateRequestBatch
{
    public function __construct(private RequestRooms $rooms, private AuditLogger $auditLogger) {}

    /**
     * @param  array{name: string, description: string|null, due_date: string, assignment_id: int|null}  $details
     * @param  list<array{unit_id: int, division_ids: list<int>, items: list<array{name: string, description: string|null, formats: list<string>, unit_division_id: int}>}>  $units
     */
    public function handle(User $creator, array $details, array $units): RequestBatch
    {
        [$batch, $documentRequests] = DB::transaction(function () use ($creator, $details, $units): array {
            $batch = (new RequestBatch)->forceFill([
                ...$details,
                'status' => DocumentRequestStatus::Terbuka,
                'created_by' => $creator->id,
            ]);
            $batch->save();

            return [$batch, collect($units)->map(fn (array $unit): DocumentRequest => $this->openRoom($batch, $unit, $creator))];
        });

        self::notify($documentRequests);

        return $batch;
    }

    /**
     * @param  array{unit_id: int, division_ids: list<int>, items: list<array{name: string, description: string|null, formats: list<string>, unit_division_id: int}>}  $data
     */
    public function openRoom(RequestBatch $batch, array $data, User $creator): DocumentRequest
    {
        $unit = Unit::query()->findOrFail($data['unit_id']);
        $documentRequest = $this->rooms->open($batch, $unit, $creator);
        $this->rooms->addDivisions($documentRequest, $data['division_ids'], $creator);
        $this->rooms->addItems($documentRequest, $data['items']);

        $this->auditLogger->record(AuditAction::DocumentRequestCreated, $documentRequest, [
            'request' => $batch->name,
            'request_batch_id' => $batch->id,
            'assignment_code' => $batch->assignment?->code,
            'unit_id' => $unit->id,
            'unit' => $unit->code,
            'divisions' => $documentRequest->divisions()->orderBy('unit_divisions.id')->pluck('name')->all(),
            'due_date' => $documentRequest->due_date->toDateString(),
            'folder_id' => $documentRequest->folder_id,
            'items' => array_column($data['items'], 'name'),
        ], $creator);

        return $documentRequest;
    }

    /**
     * @param  Collection<int, DocumentRequest>  $documentRequests
     */
    public static function notify(Collection $documentRequests): void
    {
        $documentRequests->each(fn (DocumentRequest $documentRequest) => Notification::send(
            $documentRequest->handlers(),
            new DocumentRequestReceived($documentRequest),
        ));
    }
}
