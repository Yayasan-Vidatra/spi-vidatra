<?php

namespace Database\Factories;

use App\Models\ConfidentialityAcceptance;
use App\Models\ConfidentialityStatement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConfidentialityAcceptance>
 */
class ConfidentialityAcceptanceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            // Versi yang berlaku, agar pengguna dari factory lolos gerbang kerahasiaan yang memeriksa versi terbaru.
            'confidentiality_statement_id' => fn (): int => ConfidentialityStatement::query()->max('id') ?? ConfidentialityStatement::factory()->create()->id,
            'accepted_at' => now(),
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
        ];
    }
}
