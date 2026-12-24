<?php

namespace Tests\Concerns;

use App\Enums\RoleSlug;
use App\Http\Middleware\ApplyActiveRole;
use App\Http\Middleware\EnsureTwoFactorIsVerified;
use App\Models\User;

trait InteractsWithRoles
{
    /**
     * Create a user who has passed every M1 gate (2FA and confidentiality statement).
     */
    protected function userWithRole(RoleSlug $roleSlug): User
    {
        return User::factory()->withRole($roleSlug)->withTwoFactor()->acceptedConfidentiality()->create();
    }

    /**
     * Act as the user in a session where 2FA has already been verified.
     */
    protected function actingAsVerified(User $user): static
    {
        return $this->actingAs($user)->withSession([EnsureTwoFactorIsVerified::SessionKey => true]);
    }

    /**
     * Pemegang Kepala SPI dan Auditor SPI, satu-satunya peran ganda, yang sudah melewati 2FA dan pernyataan kerahasiaan.
     */
    protected function internalAuditor(): User
    {
        return User::factory()->withRole(RoleSlug::KepalaSpi)->withRole(RoleSlug::AuditorSpi)->withTwoFactor()->acceptedConfidentiality()->create();
    }

    /**
     * Act as a holder of two roles who has chosen the given role in this session (US-55).
     */
    protected function actingAsRole(User $user, RoleSlug $roleSlug): static
    {
        return $this->actingAsVerified($user)->withSession([ApplyActiveRole::SessionKey => $roleSlug->value]);
    }

    /**
     * @return array<string, array{RoleSlug}>
     */
    public static function rolesWithoutAssignmentAccess(): array
    {
        return [
            'super admin' => [RoleSlug::SuperAdmin],
            'pengurus yayasan' => [RoleSlug::PengurusYayasan],
            'pic unit' => [RoleSlug::PicUnit],
            'peninjau tamu' => [RoleSlug::PeninjauTamu],
        ];
    }
}
