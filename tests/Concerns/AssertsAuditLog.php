<?php

namespace Tests\Concerns;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

trait AssertsAuditLog
{
    /**
     * Assert exactly one log row of the action exists for the subject, with the given properties.
     *
     * @param  array<string, mixed>|null  $properties
     */
    protected function assertAuditLogged(AuditAction $action, Model $subject, ?array $properties = null, ?User $user = null): AuditLog
    {
        $log = AuditLog::query()
            ->where('action', $action)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->sole();

        if ($properties !== null) {
            // Peran aktif ada di setiap log pengguna (US-57) dan diuji tersendiri, kecuali bila disebut di $properties.
            $this->assertEquals($properties, array_key_exists(AuditLog::ActiveRoleProperty, $properties) ? $log->properties : Arr::except($log->properties ?? [], AuditLog::ActiveRoleProperty));
        }

        if ($user !== null) {
            $this->assertSame($user->id, $log->user_id);
        }

        return $log;
    }

    /**
     * Assert the number of log rows written by the application, not counting the genesis row of the chain.
     */
    protected function assertAuditLogCount(int $expected): void
    {
        $this->assertSame($expected, AuditLog::query()->where('action', '!=', AuditAction::LogGenesis)->count());
    }
}
