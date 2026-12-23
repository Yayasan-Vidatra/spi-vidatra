<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\EscalationStatus;
use App\Models\DocumentRequest;
use App\Models\RequestItem;
use App\Models\User;
use App\Notifications\DocumentRequestEscalationResolved;
use App\Notifications\RequestItemEscalationResolved;
use Illuminate\Support\Facades\Notification;

/**
 * Menyelesaikan eskalasi permintaan dokumen (UC-17 langkah 3) saat dokumennya Diterima atau unitnya selesai. Panggil di dalam
 * transaksi; pemberitahuannya baru dikirim setelah commit.
 */
class RequestEscalations
{
    public function __construct(private AuditLogger $auditLogger, private EscalationRecipients $recipients) {}

    public function resolve(RequestItem|DocumentRequest $subject, User $actor): void
    {
        $escalation = $subject->escalations()->where('status', EscalationStatus::Diteruskan)->lockForUpdate()->first();

        if ($escalation === null) {
            return;
        }

        $escalation->forceFill(['status' => EscalationStatus::Selesai, 'resolved_at' => now()])->save();
        $documentRequest = $subject instanceof RequestItem ? $subject->documentRequest : $subject;

        $this->auditLogger->record(AuditAction::RequestItemEscalationResolved, $subject, [
            'escalation_id' => $escalation->id,
            'document_request_id' => $documentRequest->id,
            'name' => $subject instanceof RequestItem ? $subject->name : $documentRequest->batch->name,
            'escalated_at' => $escalation->escalated_at->toIso8601String(),
        ], $actor);

        // Setara tindak lanjut: Dewan Pengawas dan tim SPI diberi tahu, pelakunya sendiri tidak.
        Notification::send(
            $this->recipients->withRequestTeam($documentRequest->batch)->reject(fn (User $user): bool => $user->is($actor)),
            $subject instanceof RequestItem ? new RequestItemEscalationResolved($subject) : new DocumentRequestEscalationResolved($subject),
        );
    }
}
