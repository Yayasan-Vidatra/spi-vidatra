<?php

namespace App\Actions;

use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\ApprovalRequest;
use App\Models\User;
use App\Notifications\ApprovalRequestUpdated;
use App\Notifications\LogHashRecipientsChangeNotice;
use App\Services\AuditLogger;
use App\Services\HeadHashRecipients;
use App\Services\SensitiveActionAlerts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan pengajuan yang menunggu Dewan Pengawas di H-09 (Langkah 4a). Satu objek hanya boleh punya satu pengajuan
 * Menunggu per jenis (per pengaturan untuk ubah pengaturan). Perubahan akun diperingatkan ke Dewan Pengawas dan tim SPI (US-23); jenis lain diberitahukan ke
 * Dewan Pengawas selain pengaju.
 *
 * Aturan khusus tiap jenis (misalnya kombinasi peran) dicek pemanggil sebelum memanggil aksi ini.
 */
class SubmitApprovalRequest
{
    public function __construct(private AuditLogger $auditLogger, private SensitiveActionAlerts $alerts, private HeadHashRecipients $headHashRecipients) {}

    /**
     * @param  array<string, mixed>|null  $payload
     *
     * @throws ValidationException when the subject already has a pending request of this type
     */
    public function handle(User $requester, ApprovalType $type, ?Model $subject, string $reason, ?array $payload = null): ApprovalRequest
    {
        $approvalRequest = DB::transaction(function () use ($requester, $type, $subject, $reason, $payload): ApprovalRequest {
            $hasPendingRequest = ApprovalRequest::query()
                ->awaitingDecision()
                ->where('type', $type)
                ->when($subject, fn ($query, Model $subject) => $query->whereMorphedTo('subject', $subject), fn ($query) => $query->whereNull('subject_type'))
                // Pengajuan pengaturan yang berbeda (misalnya teks kerahasiaan dan templat) boleh menunggu bersamaan.
                ->when($type === ApprovalType::UbahPengaturan, fn ($query) => $query->where('payload->setting', $payload['setting']))
                ->lockForUpdate()
                ->exists();

            if ($hasPendingRequest) {
                throw ValidationException::withMessages(['reason' => 'Masih ada pengajuan yang sama yang menunggu persetujuan Dewan Pengawas.']);
            }

            $approvalRequest = (new ApprovalRequest)->forceFill([
                'type' => $type,
                'payload' => $payload,
                'reason' => $reason,
                'requested_by' => $requester->id,
                'status' => ApprovalStatus::Menunggu,
                'expires_at' => now()->addDays(ApprovalRequest::ValidDays),
            ]);
            if ($subject !== null) {
                $approvalRequest->subject()->associate($subject);
            }

            $approvalRequest->save();
            $approvalRequest->setRelation('requester', $requester);

            $this->auditLogger->record(AuditAction::ApprovalRequested, $approvalRequest, [
                'type' => $type->value,
                'subject' => $subject === null ? null : "{$approvalRequest->subject_type}:{$approvalRequest->subject_id}",
                'payload' => $payload,
                'reason' => $reason,
            ]);

            return $approvalRequest;
        });

        $message = "{$requester->name} mengajukan {$approvalRequest->summary()}. Alasan: {$reason}";

        if ($type === ApprovalType::PenerimaHashLog) {
            $this->headHashRecipients->notifyChange(LogHashRecipientsChangeNotice::StageRequested, $this->headHashRecipients->emails(), $payload['emails'], $requester, $reason);
        }

        if ($type->isSystemChange()) {
            $this->alerts->send(AuditAction::ApprovalRequested, "Pengajuan {$approvalRequest->summary()} menunggu persetujuan Dewan Pengawas.", $requester, approvalRequestId: $approvalRequest->id);
        } else {
            Notification::send(
                User::query()->activeWithRole(RoleSlug::DewanPengawas)->whereKeyNot($requester->id)->get(),
                new ApprovalRequestUpdated($approvalRequest, AuditAction::ApprovalRequested, "{$message} Menunggu persetujuan Dewan Pengawas."),
            );
        }

        return $approvalRequest;
    }
}
