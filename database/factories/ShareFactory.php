<?php

namespace Database\Factories;

use App\Enums\RoleSlug;
use App\Enums\SharePermission;
use App\Enums\ShareStatus;
use App\Models\Folder;
use App\Models\Share;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<Share>
 */
class ShareFactory extends Factory
{
    /**
     * Define the model's default state: an active read share of a folder to a new user, until next week.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shareable_type' => (new Folder)->getMorphClass(),
            'shareable_id' => Folder::factory(),
            'recipient_user_id' => User::factory(),
            'permission' => SharePermission::Baca,
            'allow_download' => false,
            'expires_on' => now(config('app.business_timezone'))->addWeek()->toDateString(),
            'status' => ShareStatus::Aktif,
            'shared_by' => User::factory(),
        ];
    }

    /**
     * @param  Model  $shareable  a Folder or File
     */
    public function of(Model $shareable): static
    {
        return $this->state(fn (array $attributes): array => [
            'shareable_type' => $shareable->getMorphClass(),
            'shareable_id' => $shareable->getKey(),
        ]);
    }

    public function toUser(User $user): static
    {
        return $this->state(fn (array $attributes): array => ['recipient_user_id' => $user->id, 'recipient_role' => null, 'recipient_unit_id' => null]);
    }

    public function toRole(RoleSlug $roleSlug): static
    {
        return $this->state(fn (array $attributes): array => ['recipient_user_id' => null, 'recipient_role' => $roleSlug, 'recipient_unit_id' => null]);
    }

    public function toUnit(Unit $unit): static
    {
        return $this->state(fn (array $attributes): array => ['recipient_user_id' => null, 'recipient_role' => null, 'recipient_unit_id' => $unit->id]);
    }

    public function permission(SharePermission $permission): static
    {
        return $this->state(fn (array $attributes): array => ['permission' => $permission]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => ShareStatus::Menunggu]);
    }

    public function expiresOn(string $date): static
    {
        return $this->state(fn (array $attributes): array => ['expires_on' => $date]);
    }
}
