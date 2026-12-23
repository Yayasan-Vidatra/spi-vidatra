<?php

namespace Database\Factories;

use App\Models\Unit;
use App\Models\UnitDivision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitDivision>
 */
class UnitDivisionFactory extends Factory
{
    /**
     * Define the model's default state: an active division that is not the head of the unit.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_id' => Unit::factory(),
            'name' => 'Bidang '.fake()->unique()->word(),
            'is_head' => false,
            'is_active' => true,
        ];
    }

    public function head(): static
    {
        return $this->state(fn (array $attributes): array => ['is_head' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }
}
