<?php

namespace Database\Factories;

use App\Enums\FollowUpType;
use App\Models\Assignment;
use App\Models\FollowUp;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FollowUp>
 */
class FollowUpFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'assignment_id' => Assignment::factory(),
            'type' => FollowUpType::RencanaAksi,
            'title' => null,
            'delivered_on' => now()->subDays(40)->toDateString(),
            'due_on' => now()->subDays(10)->toDateString(),
            'completed_on' => null,
            'completed_by' => null,
            'created_by' => User::factory(),
        ];
    }
}
