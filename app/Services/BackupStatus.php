<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Services\Backup\Restic;
use Carbon\CarbonImmutable;

/**
 * Hasil cadangan harian dan uji pulihkan terakhir (NF-04, Langkah 6b) dari log audit, untuk dasbor Dewan Pengawas,
 * dasbor panel Super Admin, dan sistem:cek-produksi.
 */
class BackupStatus
{
    public function __construct(private Restic $restic) {}

    /**
     * @return array{configured: bool, last: array{occurred_at: string, failed: bool, snapshot_id: string|null, problems: list<string>}|null, restoreTest: array{occurred_at: string, failed: bool, sampled_files: int, problems: list<string>}|null}
     */
    public function summary(): array
    {
        $backup = $this->latest([AuditAction::BackupCompleted, AuditAction::BackupFailed]);
        $restoreTest = $this->latest([AuditAction::RestoreTestPassed, AuditAction::RestoreTestFailed]);

        return [
            'configured' => $this->restic->isConfigured(),
            'last' => $backup === null ? null : [
                'occurred_at' => $backup->occurred_at->toIso8601String(),
                'failed' => $backup->action === AuditAction::BackupFailed,
                'snapshot_id' => $backup->properties['snapshot_id'] ?? null,
                'problems' => $backup->properties['problems'] ?? [],
            ],
            'restoreTest' => $restoreTest === null ? null : [
                'occurred_at' => $restoreTest->occurred_at->toIso8601String(),
                'failed' => $restoreTest->action === AuditAction::RestoreTestFailed,
                'sampled_files' => (int) ($restoreTest->properties['sampled_files'] ?? 0),
                'problems' => $restoreTest->properties['problems'] ?? [],
            ],
        ];
    }

    public function lastSuccessAt(): ?CarbonImmutable
    {
        $log = $this->latest([AuditAction::BackupCompleted]);

        return $log === null ? null : CarbonImmutable::instance($log->occurred_at);
    }

    /**
     * @param  list<AuditAction>  $actions
     */
    private function latest(array $actions): ?AuditLog
    {
        return AuditLog::query()->whereIn('action', $actions)->latest('id')->first();
    }
}
