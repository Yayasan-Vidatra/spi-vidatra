<?php

namespace Database\Factories;

use App\Enums\DocumentRequestStatus;
use App\Models\Assignment;
use App\Models\RequestBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RequestBatch>
 */
class RequestBatchFactory extends Factory
{
    /**
     * Define the model's default state: an open request related to an assignment, still without unit rooms.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Permintaan '.fake()->unique()->words(2, true),
            'description' => null,
            'due_date' => now()->addWeek()->toDateString(),
            'assignment_id' => Assignment::factory(),
            'status' => DocumentRequestStatus::Terbuka,
            'created_by' => User::factory(),
        ];
    }

    public function withoutAssignment(): static
    {
        return $this->state(fn (array $attributes) => ['assignment_id' => null]);
    }
}
