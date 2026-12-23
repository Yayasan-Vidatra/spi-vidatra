<?php

namespace Database\Factories;

use App\Enums\Classification;
use App\Enums\DocumentRequestStatus;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\Folder;
use App\Models\RequestBatch;
use App\Models\Unit;
use App\Models\UnitDivision;
use App\Services\RequestRooms;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentRequest>
 */
class DocumentRequestFactory extends Factory
{
    /**
     * Define the model's default state: an open unit room in its own request, which is related to an assignment of that unit.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'request_batch_id' => RequestBatch::factory(),
            'unit_id' => fn (array $attributes) => RequestBatch::query()->findOrFail($attributes['request_batch_id'])->assignment?->unit_id ?? Unit::factory(),
            'folder_id' => fn (array $attributes): Factory => Folder::factory()->state([
                'assignment_id' => null,
                'name' => 'Ruang '.fake()->unique()->numberBetween(1, 60000),
            ]),
            'status' => DocumentRequestStatus::Terbuka,
            'due_date' => fn (array $attributes): string => RequestBatch::query()->findOrFail($attributes['request_batch_id'])->due_date->toDateString(),
            'created_by' => fn (array $attributes): int => RequestBatch::query()->findOrFail($attributes['request_batch_id'])->created_by,
        ];
    }

    /**
     * Give the room its root folder and the head division with its folder, and keep the request in line with the room.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (DocumentRequest $documentRequest): void {
            $documentRequest->folder->forceFill(['document_request_id' => $documentRequest->id])->save();
            $division = $documentRequest->unit->headDivision ?? UnitDivision::factory()->head()->for($documentRequest->unit)->create(['name' => 'Kepala Unit']);
            app(RequestRooms::class)->addDivisions($documentRequest, [$division->id], $documentRequest->creator);
            $documentRequest->batch->forceFill([
                'due_date' => $documentRequest->due_date->toDateString(),
                'created_by' => $documentRequest->created_by,
                'status' => $documentRequest->batch->documentRequests()->where('status', DocumentRequestStatus::Terbuka)->exists()
                    ? DocumentRequestStatus::Terbuka
                    : DocumentRequestStatus::Selesai,
            ])->save();
        });
    }

    public function forAssignment(Assignment $assignment): static
    {
        return $this->state(fn (array $attributes) => [
            'request_batch_id' => RequestBatch::factory()->for($assignment),
        ]);
    }

    public function withoutAssignment(): static
    {
        return $this->state(fn (array $attributes) => [
            'request_batch_id' => RequestBatch::factory()->withoutAssignment(),
        ]);
    }

    /**
     * The room and its division folders are Rahasia, as when folder 02 of the related assignment is.
     */
    public function confidential(): static
    {
        return $this->afterCreating(function (DocumentRequest $documentRequest): void {
            $documentRequest->folders()->update(['classification' => Classification::Rahasia]);
            $documentRequest->folder->refresh();
        });
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DocumentRequestStatus::Selesai,
        ]);
    }
}
