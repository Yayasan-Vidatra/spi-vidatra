<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\RequestItemStatus;
use App\Models\FileVersion;
use App\Models\RequestItem;
use App\Models\User;
use App\Notifications\RequestItemReviewed;
use App\Services\AuditLogger;
use App\Services\EvidenceLinks;
use App\Services\RequestEscalations;
use App\Services\RequestRooms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Auditor menandai dokumen Diterima atau Perlu Perbaikan dengan catatan (US-44, UC-08). Diterima mengunci dokumennya untuk
 * unit sampai dibuka lagi (ReopenRequestItem), dan versi yang diterima ditautkan ke "04 Bukti Unit" penugasan terkait dalam
 * transaksi yang sama (US-53). Ruang unit menjadi Selesai saat semua dokumen di daftarnya Diterima, dan eskalasi dokumen ke Dewan Pengawas, bila ada, selesai.
 * Pengunggah dan kepala unit diberi tahu hasilnya setelah commit.
 */
class ReviewRequestItem
{
    public const string NotReviewableMessage = 'Slot ini sudah diperiksa, sedang menunggu unggahan PIC, atau penugasannya sudah ditutup. Muat ulang halaman.';

    public const string NewerVersionMessage = 'PIC baru saja mengunggah versi baru. Muat ulang halaman dan periksa versi terbaru.';

    public const string WaitingForScanMessage = 'Berkas belum bisa diperiksa karena belum dinyatakan bersih oleh pemindai antivirus.';

    public function __construct(private AuditLogger $auditLogger, private RequestEscalations $escalations, private RequestRooms $rooms, private EvidenceLinks $evidenceLinks) {}

    public function handle(User $reviewer, RequestItem $item, RequestItemStatus $result, string $note, int $versionId): RequestItem
    {
        $item = DB::transaction(fn (): RequestItem => $this->review($reviewer, $item, $result, $note, $versionId));

        Notification::send($item->reviewRecipients(), new RequestItemReviewed($item));

        if ($item->status === RequestItemStatus::Diterima) {
            $this->evidenceLinks->notifyNewerVersion($item, $reviewer);
        }

        return $item;
    }

    private function review(User $reviewer, RequestItem $item, RequestItemStatus $result, string $note, int $versionId): RequestItem
    {
        // Kunci ruang lalu dokumennya agar unggahan ulang PIC dan pemeriksaan oleh auditor lain tidak saling menimpa.
        $documentRequest = $this->rooms->lock($item->documentRequest);
        $item = RequestItem::query()->lockForUpdate()->findOrFail($item->id)->setRelation('documentRequest', $documentRequest);

        if (Gate::forUser($reviewer)->denies('review', $item)) {
            throw ValidationException::withMessages(['result' => self::NotReviewableMessage]);
        }

        $version = FileVersion::query()->findOrFail($item->file->current_version_id);

        if ($version->id !== $versionId) {
            throw ValidationException::withMessages(['result' => self::NewerVersionMessage]);
        }

        if (! $version->hasPassedScan()) {
            throw ValidationException::withMessages(['result' => self::WaitingForScanMessage]);
        }

        $isAccepted = $result === RequestItemStatus::Diterima;

        $item->forceFill([
            'status' => $result,
            'reviewer_note' => $note,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            // Versi yang pernah diterima tetap tercatat walau versi berikutnya perlu diperbaiki (US-45).
            'accepted_version_id' => $isAccepted ? $version->id : $item->accepted_version_id,
            'evidence_link_pending_since' => null,
        ])->save();

        $this->auditLogger->record(AuditAction::RequestItemReviewed, $item, [
            'document_request_id' => $documentRequest->id,
            'unit' => $documentRequest->unit->code,
            'name' => $item->name,
            'result' => $result->value,
            'note' => $note,
            'file_id' => $item->file_id,
            'version' => $version->version_number,
            'version_id' => $version->id,
        ], $reviewer);

        if ($isAccepted) {
            $this->evidenceLinks->linkAccepted($item, $reviewer);
            $this->escalations->resolve($item, $reviewer);
            $this->rooms->completeWhenAllAccepted($documentRequest, $reviewer);
        }

        return $item;
    }
}
