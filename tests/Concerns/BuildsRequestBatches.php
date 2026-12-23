<?php

namespace Tests\Concerns;

use App\Actions\CreateRequestBatch;
use App\Enums\ScanStatus;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\Folder;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\UnitDivision;
use App\Models\User;

/**
 * Permintaan dokumen beserta ruang, folder bidang, dan isinya, dibuat lewat alur aplikasinya sendiri.
 */
trait BuildsRequestBatches
{
    use InteractsWithFiles;

    protected function unit(string $code): Unit
    {
        return Unit::query()->where('code', $code)->sole();
    }

    protected function division(string $unitCode, string $name): UnitDivision
    {
        return $this->unit($unitCode)->divisions()->where('name', $name)->sole();
    }

    /**
     * PIC aktif yang memegang bidang-bidang itu; tanpa bidang bila tidak disebut.
     */
    protected function picOf(string $unitCode, string ...$divisions): User
    {
        $pic = User::factory()->picOf($this->unit($unitCode))->withTwoFactor()->acceptedConfidentiality()->create();
        $pic->divisions()->attach(array_map(fn (string $name): int => $this->division($unitCode, $name)->id, $divisions));

        return $pic->load('divisions');
    }

    /**
     * @param  array<string, list<string>>  $units  nama bidang per kode unit
     * @param  array<string, string>  $documents  nama bidang per nama dokumen yang diminta, untuk setiap unit
     */
    protected function requestBatch(User $creator, array $units, array $documents = [], ?Assignment $assignment = null, ?string $dueDate = null): RequestBatch
    {
        return app(CreateRequestBatch::class)->handle(
            $creator,
            [
                'name' => 'Pemeriksaan kas',
                'description' => null,
                'due_date' => $dueDate ?? now(config('app.business_timezone'))->addWeek()->toDateString(),
                'assignment_id' => $assignment?->id,
            ],
            collect($units)->map(fn (array $divisions, string $code): array => [
                'unit_id' => $this->unit($code)->id,
                'division_ids' => array_map(fn (string $name): int => $this->division($code, $name)->id, $divisions),
                'items' => collect($documents)->map(fn (string $division, string $name): array => [
                    'name' => $name,
                    'description' => null,
                    'formats' => ['pdf'],
                    'unit_division_id' => $this->division($code, $division)->id,
                ])->values()->all(),
            ])->values()->all(),
        );
    }

    protected function room(RequestBatch $batch, string $unitCode = 'SMP'): DocumentRequest
    {
        return $batch->documentRequests()->where('unit_id', $this->unit($unitCode)->id)->sole();
    }

    protected function divisionFolder(DocumentRequest $room, string $division): Folder
    {
        return $room->folders()->where('name', $division)->whereNotNull('unit_division_id')->sole();
    }

    /**
     * Berkas unggahan bebas di sebuah folder bidang.
     */
    protected function freeUpload(Folder $folder, User $uploader, string $name = 'Catatan.pdf', ScanStatus $scanStatus = ScanStatus::Bersih): File
    {
        $file = $this->storedFile($folder, $uploader, $scanStatus, ['original_name' => $name, 'classification' => $folder->classification]);
        $file->versions()->update(['uploaded_by' => $uploader->id]);
        RequestItem::factory()->unrequested()->create([
            'document_request_id' => $folder->document_request_id,
            'unit_division_id' => $folder->unit_division_id,
            'name' => pathinfo($name, PATHINFO_FILENAME),
            'file_id' => $file->id,
            'submitted_at' => now(),
        ]);

        return $file->fresh();
    }

    /**
     * @return array{int, DocumentRequest}
     */
    protected function roomRoute(DocumentRequest $room): array
    {
        return [$room->request_batch_id, $room];
    }
}
