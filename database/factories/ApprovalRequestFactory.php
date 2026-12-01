<?php

namespace Database\Factories;

use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\RoleSlug;
use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<ApprovalRequest>
 */
class ApprovalRequestFactory extends Factory
{
    /**
     * Define the model's default state: a pending 2FA reset requested by a Super Admin.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => ApprovalType::ResetDuaFaktor,
            'subject_type' => (new User)->getMorphClass(),
            'subject_id' => User::factory(),
            'payload' => null,
            'reason' => 'Ponsel hilang.',
            'requested_by' => User::factory()->withRole(RoleSlug::SuperAdmin),
            'status' => ApprovalStatus::Menunggu,
            'expires_at' => now()->addDays(ApprovalRequest::ValidDays),
        ];
    }

    public function about(Model $subject): static
    {
        return $this->state(fn (array $attributes): array => [
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
        ]);
    }

    /**
     * @param  list<RoleSlug>  $roleSlugs
     */
    public function roleChange(array $roleSlugs, bool $isChair = false, ?int $unitId = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => ApprovalType::PerubahanPeran,
            'payload' => [
                'roles' => array_map(fn (RoleSlug $roleSlug): string => $roleSlug->value, $roleSlugs),
                'is_chair' => $isChair,
                'unit_id' => $unitId,
            ],
        ]);
    }

    public function ofType(ApprovalType $type): static
    {
        return $this->state(fn (array $attributes): array => ['type' => $type]);
    }
}
