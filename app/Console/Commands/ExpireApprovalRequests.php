<?php

namespace App\Console\Commands;

use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Models\ApprovalRequest;
use App\Notifications\ApprovalRequestUpdated;
use App\Services\AuditLogger;
use App\Services\SensitiveActionAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Membatalkan pengajuan H-09 yang tidak diputuskan dalam 7 hari (US-22, UC-15 langkah 4): dicatat di log audit, pengaju
 * diberi tahu, dan pembatalan perubahan akun diperingatkan (US-23). Pengajuan yang lewat batas waktu sudah tidak bisa
 * diputuskan walau perintah ini belum berjalan. Dijalankan scheduler setiap jam, dan bisa dijalankan manual.
 */
#[Signature('persetujuan:batalkan-kedaluwarsa')]
#[Description('Membatalkan pengajuan persetujuan yang lewat 7 hari')]
class ExpireApprovalRequests extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(AuditLogger $auditLogger, SensitiveActionAlerts $alerts): int
    {
        $expiredCount = 0;

        ApprovalRequest::query()
            ->where('status', ApprovalStatus::Menunggu)
            ->where('expires_at', '<=', now())
            ->with(['subject', 'requester'])
            ->lazyById()
            ->each(function (ApprovalRequest $approvalRequest) use ($auditLogger, $alerts, &$expiredCount): void {
                DB::transaction(function () use ($approvalRequest, $auditLogger): void {
                    $approvalRequest->forceFill(['status' => ApprovalStatus::Kedaluwarsa])->save();

                    $auditLogger->record(AuditAction::ApprovalExpired, $approvalRequest, ['type' => $approvalRequest->type->value]);
                });

                $message = "Pengajuan {$approvalRequest->summary()} batal karena tidak diputuskan dalam ".ApprovalRequest::ValidDays.' hari.';
                $approvalRequest->requester->notify(new ApprovalRequestUpdated($approvalRequest, AuditAction::ApprovalExpired, $message));

                if ($approvalRequest->type->isAccountChange()) {
                    $alerts->send(AuditAction::ApprovalExpired, $message, actorName: 'Sistem', fromServer: true);
                }

                $expiredCount++;
            });

        $this->info("{$expiredCount} pengajuan dibatalkan karena lewat ".ApprovalRequest::ValidDays.' hari.');

        return self::SUCCESS;
    }
}
