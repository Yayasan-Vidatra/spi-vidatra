<?php

namespace Database\Factories;

use App\Enums\RequestItemStatus;
use App\Models\DocumentRequest;
use App\Models\RequestItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RequestItem>
 */
class RequestItemFactory extends Factory
{
    /**
     * Define the model's default state: a requested document of the room's first division, still waiting for the unit's upload.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'document_request_id' => DocumentRequest::factory(),
            'unit_division_id' => fn (array $attributes): int => DocumentRequest::query()->findOrFail($attributes['document_request_id'])->divisions()->value('unit_divisions.id'),
            'is_requested' => true,
            'sort_order' => fake()->unique()->numberBetween(1, 60000),
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'description' => null,
            'accepted_extensions' => ['pdf'],
            'status' => RequestItemStatus::Menunggu,
        ];
    }

    /**
     * A free upload of the unit, outside the list of requested documents.
     */
    public function unrequested(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_requested' => false,
            'accepted_extensions' => [],
            'status' => RequestItemStatus::Diunggah,
        ]);
    }

    public function withStatus(RequestItemStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }
}
