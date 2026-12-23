<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\Share;
use App\Models\UnitDivision;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * Halaman tujuan notifikasi: permintaan yang dirujuk notifikasi, di H-07 atau H-08 sesuai hak pengguna saat ini, atau
 * penugasannya (H-05) untuk notifikasi tanpa permintaan, atau H-09/H-10 untuk notifikasi berbagi.
 */
class NotificationLinks
{
    /**
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return array<string, string> notification id → target URL, only for notifications with a page the user may open
     */
    public function targets(User $user, Collection $notifications): array
    {
        $documentRequests = DocumentRequest::query()
            ->with('assignment')
            ->findMany($notifications->pluck('data.document_request_id')->filter()->unique()->values())
            ->keyBy('id');

        $assignments = Assignment::query()
            ->findMany($notifications->whereNull('data.document_request_id')->pluck('data.assignment_id')->filter()->unique()->values())
            ->keyBy('id');

        return $notifications
            ->mapWithKeys(fn (DatabaseNotification $notification): array => [
                $notification->id => match (true) {
                    isset($notification->data['share_id']), isset($notification->data['approval_request_id']) => $this->approvalOrSharingUrl($user),
                    isset($notification->data['audit_log_page']) => $user->can('viewAny', AuditLog::class) ? route('log-audit.index') : null,
                    isset($notification->data['division_page']) => $user->can('manage', UnitDivision::class) ? route('bidang-pic.index') : null,
                    isset($notification->data['document_request_id']) => $this->requestUrl($user, $documentRequests->get($notification->data['document_request_id'])),
                    default => $this->assignmentUrl($user, $assignments->get($notification->data['assignment_id'] ?? null)),
                },
            ])
            ->filter()
            ->all();
    }

    /**
     * Notifikasi berbagi dan pengajuan mengarah ke H-09 untuk Dewan Pengawas, dan notifikasi berbagi ke H-10 untuk
     * penerima.
     */
    private function approvalOrSharingUrl(User $user): ?string
    {
        return match (true) {
            $user->can('viewApprovals', Share::class) => route('persetujuan.index'),
            $user->can('viewSharedWithMe', Share::class) => route('dibagikan.index'),
            default => null,
        };
    }

    private function assignmentUrl(User $user, ?Assignment $assignment): ?string
    {
        return $assignment !== null && $user->can('view', $assignment) ? route('penugasan.show', $assignment) : null;
    }

    private function requestUrl(User $user, ?DocumentRequest $documentRequest): ?string
    {
        return match (true) {
            $documentRequest === null => null,
            $user->can('view', $documentRequest) => route('penugasan.permintaan.show', [$documentRequest->assignment_id, $documentRequest]),
            $user->can('viewForUnit', $documentRequest) => route('permintaan-unit.show', $documentRequest),
            default => null,
        };
    }
}
