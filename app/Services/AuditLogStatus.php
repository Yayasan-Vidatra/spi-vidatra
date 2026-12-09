<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;

/**
 * Status rantai log audit (US-24) dan salinan harian (US-25), untuk H-11, dasbor Dewan Pengawas, dan dasbor panel
 * Super Admin.
 */
class AuditLogStatus
{
    public function __construct(private HeadHashRecipients $headHashRecipients, private GoogleDriveUploader $googleDriveUploader) {}

    /**
     * @return array{occurred_at: string, user: string, is_valid: bool, checked_rows: int, broken_at_id: int|null}|null
     */
    public function lastVerification(): ?array
    {
        $log = AuditLog::query()->where('action', AuditAction::LogVerified)->with('user:id,name')->latest('id')->first();

        return $log === null ? null : [
            'occurred_at' => $log->occurred_at->toIso8601String(),
            'user' => $log->user instanceof User ? $log->user->name : 'Sistem',
            'is_valid' => (bool) $log->properties['is_valid'],
            'checked_rows' => (int) $log->properties['checked_rows'],
            'broken_at_id' => $log->properties['broken_at_id'],
        ];
    }

    /**
     * Penerima hash ujung rantai dan hasil salinan harian terakhir (US-25).
     *
     * @return array{recipients: list<string>, drive_configured: bool, last: array{occurred_at: string, date: string, failed: bool, upload: string, problems: list<string>}|null}
     */
    public function dailyCopy(): array
    {
        $log = AuditLog::query()->whereIn('action', [AuditAction::LogCopied, AuditAction::LogCopyFailed])->latest('id')->first();

        return [
            'recipients' => $this->headHashRecipients->emails(),
            'drive_configured' => $this->googleDriveUploader->isConfigured(),
            'last' => $log === null ? null : [
                'occurred_at' => $log->occurred_at->toIso8601String(),
                'date' => $log->properties['date'],
                'failed' => $log->action === AuditAction::LogCopyFailed,
                'upload' => $log->properties['upload'],
                'problems' => $log->properties['problems'] ?? [],
            ],
        ];
    }
}
