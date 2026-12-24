<?php

namespace App\Services;

use App\Http\Controllers\AssignmentController;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\Role;
use App\Models\Share;
use App\Models\UnitDivision;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * Halaman tujuan notifikasi: ruang unit permintaan yang dirujuk notifikasi (H-17) bila pengguna masih berhak, atau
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
            ->with('batch.assignment')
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
                    default => $this->assignmentUrl($user, $assignments->get($notification->data['assignment_id'] ?? null), $notification->data),
                },
            ])
            ->filter()
            ->all();
    }

    /**
     * Notifikasi yang halamannya hanya bisa dibuka dengan peran lain yang juga dipegang pengguna (US-56).
     *
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return array<string, string> notification id → nama peran
     */
    public function otherRoles(User $user, Collection $notifications): array
    {
        if ($notifications->isEmpty() || ! $user->holdsMultipleRoles()) {
            return [];
        }

        return $user->orderedRoles()
            ->reject(fn (Role $role): bool => $user->hasRole($role->slug))
            ->reduce(fn (array $names, Role $role): array => $names + array_fill_keys(array_keys($this->targets($user->asRole($role->slug), $notifications)), $role->name), []);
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

    /**
     * Langsung ke tab atau folder yang dibicarakan notifikasinya.
     *
     * @param  array<string, mixed>  $data
     */
    private function assignmentUrl(User $user, ?Assignment $assignment, array $data): ?string
    {
        if ($assignment === null || $user->cannot('view', $assignment)) {
            return null;
        }

        return route('penugasan.show', ['assignment' => $assignment, ...match (true) {
            isset($data['follow_up_id']) => ['tab' => AssignmentController::FollowUpTab],
            isset($data['folder_id']) => ['folder' => $data['folder_id']],
            default => [],
        }]);
    }

    private function requestUrl(User $user, ?DocumentRequest $documentRequest): ?string
    {
        return $documentRequest !== null && $user->can('view', $documentRequest)
            ? route('permintaan-dokumen.ruang.show', [$documentRequest->request_batch_id, $documentRequest])
            : null;
    }
}
