<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\DocumentRequestStatus;
use App\Enums\RequestItemStatus;
use App\Models\RequestItem;
use App\Models\User;
use App\Notifications\RequestItemReviewed;
use App\Services\AuditLogger;
use App\Services\RequestRooms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Membuka lagi dokumen yang sudah Diterima (US-45): statusnya menjadi Perlu Perbaikan dengan alasan, dan unit serta permintaan
 * yang sudah selesai terbuka kembali. Versi yang pernah diterima tetap tersimpan di accepted_version_id dan di log. Bila tenggat
 * permintaan sudah lewat, dokumen itu mendapat tenggat perbaikannya sendiri.
 */
class ReopenRequestItem
{
    public const string NotReopenableMessage = 'Dokumen ini tidak bisa dibuka lagi. Muat ulang halaman.';

    public const string CorrectionDueDateMessage = 'Tenggat permintaan sudah lewat, jadi tenggat perbaikan wajib diisi.';

    public function __construct(private AuditLogger $auditLogger, private RequestRooms $rooms) {}

    public function handle(User $user, RequestItem $item, string $reason, ?string $correctionDueDate): RequestItem
    {
        $item = DB::transaction(fn (): RequestItem => $this->reopen($user, $item, $reason, $correctionDueDate));

        Notification::send($item->reviewRecipients(), new RequestItemReviewed($item));

        return $item;
    }

    private function reopen(User $user, RequestItem $item, string $reason, ?string $correctionDueDate): RequestItem
    {
        $documentRequest = $this->rooms->lock($item->documentRequest);
        $item = RequestItem::query()->lockForUpdate()->findOrFail($item->id)->setRelation('documentRequest', $documentRequest);

        if (Gate::forUser($user)->denies('reopen', $item)) {
            throw ValidationException::withMessages(['reason' => self::NotReopenableMessage]);
        }

        $isPastDue = $documentRequest->isPastDue();

        if ($isPastDue && $correctionDueDate === null) {
            throw ValidationException::withMessages(['correction_due_date' => self::CorrectionDueDateMessage]);
        }

        $item->forceFill([
            'status' => RequestItemStatus::PerluPerbaikan,
            'reviewer_note' => $reason,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'evidence_copy_pending_since' => null,
            'correction_due_date' => $isPastDue ? $correctionDueDate : null,
            'correction_due_date_set_at' => $isPastDue ? now() : null,
            'correction_due_soon_reminded_at' => null,
            'correction_due_today_reminded_at' => null,
        ])->save();

        $wasCompleted = $documentRequest->status === DocumentRequestStatus::Selesai;

        $this->auditLogger->record(AuditAction::RequestItemReopened, $item, [
            'document_request_id' => $documentRequest->id,
            'unit' => $documentRequest->unit->code,
            'name' => $item->name,
            'reason' => $reason,
            'file_id' => $item->file_id,
            'accepted_version' => $item->acceptedVersion->version_number,
            'accepted_version_id' => $item->accepted_version_id,
            'correction_due_date' => $item->correction_due_date?->toDateString(),
            'room_reopened' => $wasCompleted,
        ], $user);

        if ($wasCompleted) {
            $this->rooms->reopen($documentRequest);
        }

        return $item;
    }
}
