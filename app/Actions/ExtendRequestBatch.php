<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\DocumentRequest;
use App\Models\RequestBatch;
use App\Models\User;
use App\Notifications\DocumentRequestReceived;
use App\Services\AuditLogger;
use App\Services\RequestRooms;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Menambah unit, bidang, atau dokumen ke permintaan yang berjalan (US-46). Yang sudah ada tidak berubah; ruang yang sudah
 * selesai dan mendapat tambahan terbuka kembali. Hanya yang menangani tambahannya yang diberi tahu.
 */
class ExtendRequestBatch
{
    public const string PastDueMessage = 'Tenggat permintaan ini sudah lewat. Perpanjang tenggatnya dulu, lalu tambahkan isinya.';

    public const string NotExtendableMessage = 'Permintaan ini tidak bisa ditambah lagi. Muat ulang halaman.';

    public function __construct(
        private CreateRequestBatch $createRequestBatch,
        private RequestRooms $rooms,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  list<array{unit_id: int, division_ids: list<int>, items: list<array{name: string, description: string|null, formats: list<string>, unit_division_id: int}>}>  $units
     */
    public function handle(User $user, RequestBatch $batch, array $units): RequestBatch
    {
        try {
            return $this->extend($user, $batch, $units);
        } catch (UniqueConstraintViolationException) {
            // Orang lain menambah dokumen bernama sama setelah isian ini diperiksa.
            throw ValidationException::withMessages(['units' => self::NotExtendableMessage]);
        }
    }

    /**
     * @param  list<array{unit_id: int, division_ids: list<int>, items: list<array{name: string, description: string|null, formats: list<string>, unit_division_id: int}>}>  $units
     */
    private function extend(User $user, RequestBatch $batch, array $units): RequestBatch
    {
        $newRooms = collect();
        $extensions = [];

        $batch = DB::transaction(function () use ($user, $batch, $units, &$newRooms, &$extensions): RequestBatch {
            // Dikunci agar dua auditor yang menambah unit yang sama tidak membuat dua ruang.
            $locked = RequestBatch::query()->lockForUpdate()->findOrFail($batch->id);
            $refusal = match (true) {
                Gate::forUser($user)->denies('conduct', $locked) => self::NotExtendableMessage,
                $locked->isPastDue() => self::PastDueMessage,
                default => null,
            };

            if ($refusal !== null) {
                throw ValidationException::withMessages(['units' => $refusal]);
            }

            foreach ($units as $unit) {
                $documentRequest = $locked->documentRequests()->where('unit_id', $unit['unit_id'])->lockForUpdate()->first();

                if ($documentRequest === null) {
                    $documentRequest = $this->createRequestBatch->openRoom($locked, $unit, $user);
                    $newRooms->push($documentRequest);
                } else {
                    $extensions[] = [$documentRequest, $this->extendRoom($documentRequest, $unit, $user), count($unit['items'])];
                }

                $this->rooms->reopen($documentRequest);
            }

            return $locked->refresh();
        });

        CreateRequestBatch::notify($newRooms);

        foreach ($extensions as [$documentRequest, $divisionIds, $itemCount]) {
            Notification::send($documentRequest->handlers($divisionIds), new DocumentRequestReceived($documentRequest, $itemCount));
        }

        return $batch;
    }

    /**
     * @param  array{unit_id: int, division_ids: list<int>, items: list<array{name: string, description: string|null, formats: list<string>, unit_division_id: int}>}  $data
     * @return list<int> bidang yang mendapat tambahan
     */
    private function extendRoom(DocumentRequest $documentRequest, array $data, User $user): array
    {
        $addedDivisionIds = $this->rooms->addDivisions($documentRequest, $data['division_ids'], $user);
        $this->rooms->addItems($documentRequest, $data['items']);

        $this->auditLogger->record(AuditAction::DocumentRequestExtended, $documentRequest, [
            'request' => $documentRequest->batch->name,
            'unit' => $documentRequest->unit->code,
            'divisions' => $documentRequest->divisions()->whereKey($addedDivisionIds)->pluck('name')->all(),
            'items' => array_column($data['items'], 'name'),
        ], $user);

        return array_values(array_unique([...$addedDivisionIds, ...array_column($data['items'], 'unit_division_id')]));
    }
}
