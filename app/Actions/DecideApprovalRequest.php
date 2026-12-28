<?php

namespace App\Actions;

use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\ApprovalRequest;
use App\Models\File;
use App\Models\User;
use App\Notifications\ApprovalRequestUpdated;
use App\Notifications\LogHashRecipientsChangeNotice;
use App\Services\AccountChanges;
use App\Services\AuditLogger;
use App\Services\HeadHashRecipients;
use App\Services\SensitiveActionAlerts;
use App\Services\SettingChanges;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Keputusan Dewan Pengawas atas pengajuan di H-09 (US-22, UC-15, Langkah 4a). Disetujui: perubahannya langsung berlaku
 * setelah aturannya dicek ulang. Pengaju diberi tahu; keputusan pengganti juga dikirim ke Ketua; keputusan atas
 * perubahan akun diperingatkan ke Dewan Pengawas dan tim SPI (US-23).
 */
class DecideApprovalRequest
{
    public function __construct(
        private AuditLogger $auditLogger,
        private AccountChanges $accountChanges,
        private SensitiveActionAlerts $alerts,
        private ReopenAssignment $reopenAssignment,
        private PurgeFile $purgeFile,
        private HeadHashRecipients $headHashRecipients,
        private SettingChanges $settingChanges,
    ) {}

    /**
     * @throws ValidationException when the change can no longer be applied
     */
    public function handle(User $decider, ApprovalRequest $approvalRequest, bool $approves, ?string $reason): void
    {
        if ($approves && ($refusal = $this->refusal($approvalRequest)) !== null) {
            throw ValidationException::withMessages(['decision' => "Pengajuan tidak bisa disetujui: {$refusal} Tolak pengajuan ini bila tidak lagi relevan."]);
        }

        $bySubstitute = $approvalRequest->needsSubstituteReason($decider);
        $action = $approves ? AuditAction::ApprovalApproved : AuditAction::ApprovalRejected;

        DB::transaction(function () use ($decider, $approvalRequest, $approves, $reason, $bySubstitute, $action): void {
            $approvalRequest->forceFill([
                'status' => $approves ? ApprovalStatus::Disetujui : ApprovalStatus::Ditolak,
                'decided_by' => $decider->id,
                'decided_at' => now(),
                'decision_reason' => $reason,
            ])->save();

            $this->auditLogger->record($action, $approvalRequest, [
                'type' => $approvalRequest->type->value,
                'subject' => $approvalRequest->subject_type === null ? null : "{$approvalRequest->subject_type}:{$approvalRequest->subject_id}",
                'reason' => $reason,
                'by_substitute' => $bySubstitute,
            ]);

            if ($approves) {
                $this->apply($approvalRequest, $decider);
            }
        });

        $verdict = $approves ? 'menyetujui' : 'menolak';
        $message = "{$decider->name} {$verdict} pengajuan {$approvalRequest->summary()}.".($reason === null ? '' : " Alasan: {$reason}");

        $approvalRequest->requester->notify(new ApprovalRequestUpdated($approvalRequest, $action, $message));

        if ($bySubstitute) {
            Notification::send(
                User::query()->activeWithRole(RoleSlug::DewanPengawas)->get()->filter->isOversightChair(),
                new ApprovalRequestUpdated($approvalRequest, $action, "Sebagai pengganti Ketua: {$message}"),
            );
        }

        if ($approvalRequest->type->isSystemChange()) {
            $this->alerts->send($action, ucfirst("{$verdict} pengajuan {$approvalRequest->summary()}."), $decider);
        }
    }

    /**
     * Alasan pengajuan tidak bisa diterapkan lagi, dicek ulang karena keadaan bisa berubah selama menunggu.
     */
    private function refusal(ApprovalRequest $approvalRequest): ?string
    {
        $subject = $approvalRequest->subject;

        return match ($approvalRequest->type) {
            ApprovalType::PerubahanPeran => $this->accountChanges->roleChangeRefusal(
                $subject,
                $this->roleSlugs($approvalRequest),
                (bool) $approvalRequest->payload['is_chair'],
                $approvalRequest->payload['unit_id'] ?? null,
            ),
            ApprovalType::NonaktifkanAkun => $this->accountChanges->deactivationRefusal($subject),
            ApprovalType::ResetDuaFaktor => null,
            ApprovalType::BukaKunciPenugasan => $subject->isClosed() ? null : 'Penugasan sudah aktif.',
            ApprovalType::PenerimaHashLog => $this->headHashRecipients->refusal($approvalRequest->payload['emails']),
            ApprovalType::UbahPengaturan => $this->settingChanges->refusal($approvalRequest->payload),
            ApprovalType::HapusPermanen => match (true) {
                ! $subject->trashed() => 'Berkas sudah tidak di Tempat Sampah.',
                $subject->links()->exists() => File::LinkedMessage,
                ! $subject->isReadyForPurge() => 'Berkas belum 30 hari di Tempat Sampah.',
                ! $this->folderAcceptsChanges($subject) => 'Folder berkas terkunci, terarsip, atau penugasannya ditutup.',
                default => null,
            },
            ApprovalType::HapusBerkas => match (true) {
                $subject->trashed() => 'Berkas sudah di Tempat Sampah.',
                $subject->links()->exists() => File::LinkedMessage,
                ! $this->folderAcceptsChanges($subject) => 'Folder berkas terkunci, terarsip, atau penugasannya ditutup.',
                default => null,
            },
        };
    }

    private function folderAcceptsChanges(File $file): bool
    {
        $folder = $file->folder;

        return ! $folder->is_locked && ! $folder->isArchived() && ! (bool) $folder->relatedAssignment()?->isClosed();
    }

    private function apply(ApprovalRequest $approvalRequest, User $decider): void
    {
        $subject = $approvalRequest->subject;

        match ($approvalRequest->type) {
            ApprovalType::PerubahanPeran => $this->accountChanges->changeRoles(
                $subject,
                $this->roleSlugs($approvalRequest),
                (bool) $approvalRequest->payload['is_chair'],
                $approvalRequest->payload['unit_id'] ?? null,
                $decider,
            ),
            ApprovalType::ResetDuaFaktor => $this->accountChanges->resetTwoFactor($subject, $decider, ['approval_request_id' => $approvalRequest->id]),
            ApprovalType::NonaktifkanAkun => $this->accountChanges->deactivate($subject, $decider, ['approval_request_id' => $approvalRequest->id]),
            ApprovalType::BukaKunciPenugasan => $this->reopenAssignment->handle($subject, $decider, $approvalRequest->reason),
            ApprovalType::HapusPermanen => $this->purgeFile->handle($subject),
            ApprovalType::HapusBerkas => $this->moveToTrash($approvalRequest),
            ApprovalType::PenerimaHashLog => $this->replaceHeadHashRecipients($approvalRequest, $decider),
            ApprovalType::UbahPengaturan => $this->settingChanges->apply($approvalRequest->payload, $decider, $approvalRequest),
        };
    }

    /**
     * Daftar penerima hash log diganti; alamat lama dan baru diberi tahu setelah perubahan tersimpan.
     */
    private function replaceHeadHashRecipients(ApprovalRequest $approvalRequest, User $decider): void
    {
        $previous = $this->headHashRecipients->emails();
        $this->headHashRecipients->replace($approvalRequest->payload['emails'], $decider, $approvalRequest);

        DB::afterCommit(fn () => $this->headHashRecipients->notifyChange(
            LogHashRecipientsChangeNotice::StageApplied,
            $previous,
            $approvalRequest->payload['emails'],
            $decider,
            $approvalRequest->reason,
        ));
    }

    /**
     * Berkas milik orang lain dipindah ke Tempat Sampah atas nama pengaju, sehingga Kepala SPI atau Dewan Pengawas masih
     * bisa memulihkannya.
     */
    private function moveToTrash(ApprovalRequest $approvalRequest): void
    {
        $file = $approvalRequest->subject;
        $file->forceFill(['deleted_by' => $approvalRequest->requested_by])->save();
        $file->delete();

        $this->auditLogger->record(AuditAction::FileDeleted, $file, [
            'name' => $file->original_name,
            'folder_id' => $file->folder_id,
            'approval_request_id' => $approvalRequest->id,
        ]);
    }

    /**
     * @return list<RoleSlug>
     */
    private function roleSlugs(ApprovalRequest $approvalRequest): array
    {
        return RoleSlug::tryFromCombination(implode('+', $approvalRequest->payload['roles'])) ?? [];
    }
}
