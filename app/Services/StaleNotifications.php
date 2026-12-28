<?php

namespace App\Services;

use App\Enums\ApprovalType;
use App\Enums\RoleSlug;
use App\Models\ApprovalRequest;
use App\Models\DocumentRequest;
use App\Models\Share;
use App\Models\User;
use App\Notifications\ApprovalRequestUpdated;
use App\Notifications\AssignmentStatusChanged;
use App\Notifications\AuditHeadHashReport;
use App\Notifications\DocumentRequestDueDateChanged;
use App\Notifications\DocumentRequestDueSoon;
use App\Notifications\DocumentRequestDueToday;
use App\Notifications\DocumentRequestEscalationResolved;
use App\Notifications\DocumentRequestReceived;
use App\Notifications\FollowUpEscalated;
use App\Notifications\FollowUpEscalationResolved;
use App\Notifications\GoogleAdminLogReviewDue;
use App\Notifications\LinkedDocumentHasNewerVersion;
use App\Notifications\LogHashRecipientsChangeNotice;
use App\Notifications\PicWithoutDivision;
use App\Notifications\RequestItemCorrectionDue;
use App\Notifications\RequestItemEscalationResolved;
use App\Notifications\RequestItemInfected;
use App\Notifications\RequestItemReviewed;
use App\Notifications\RequestItemsEscalated;
use App\Notifications\RequestItemUploaded;
use App\Notifications\RestoreTestCompleted;
use App\Notifications\SensitiveActionAlert;
use App\Notifications\ShareUpdated;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * Notifikasi tersimpan yang tidak lagi berhak diterima peran pengguna saat ini (keputusan Langkah 6a, pilihan B analisis
 * 5b): dihapus di setiap jalur perubahan peran, karena teksnya bisa memuat hal yang hanya boleh dibaca peran lama
 * (misalnya IP login Super Admin untuk Dewan Pengawas). Tautannya sendiri sudah dicek ulang saat dibuka.
 */
class StaleNotifications
{
    /**
     * Peran yang berhak menerima tiap kelas notifikasi; satu-satunya sumber. null: hanya surel ke alamat, tidak tersimpan.
     * ApprovalRequestUpdated dan ShareUpdated dipersempit lagi per pengajuan dan per share; notifikasi PIC per unit.
     *
     * @var array<class-string, list<RoleSlug>|null>
     */
    public const array EligibleRoles = [
        ApprovalRequestUpdated::class => [RoleSlug::SuperAdmin, RoleSlug::DewanPengawas, RoleSlug::KepalaSpi, RoleSlug::AuditorSpi],
        AssignmentStatusChanged::class => [RoleSlug::DewanPengawas, RoleSlug::KepalaSpi],
        AuditHeadHashReport::class => null,
        DocumentRequestDueDateChanged::class => [RoleSlug::PicUnit],
        DocumentRequestDueSoon::class => [RoleSlug::PicUnit],
        DocumentRequestDueToday::class => [RoleSlug::PicUnit],
        DocumentRequestEscalationResolved::class => [RoleSlug::DewanPengawas, RoleSlug::KepalaSpi, RoleSlug::AuditorSpi],
        DocumentRequestReceived::class => [RoleSlug::PicUnit],
        FollowUpEscalated::class => [RoleSlug::DewanPengawas, RoleSlug::KepalaSpi],
        FollowUpEscalationResolved::class => [RoleSlug::DewanPengawas, RoleSlug::KepalaSpi, RoleSlug::AuditorSpi],
        GoogleAdminLogReviewDue::class => [RoleSlug::DewanPengawas],
        LinkedDocumentHasNewerVersion::class => [RoleSlug::DewanPengawas, RoleSlug::KepalaSpi, RoleSlug::AuditorSpi],
        LogHashRecipientsChangeNotice::class => null,
        PicWithoutDivision::class => [RoleSlug::KepalaSpi],
        RequestItemCorrectionDue::class => [RoleSlug::PicUnit],
        RequestItemEscalationResolved::class => [RoleSlug::DewanPengawas, RoleSlug::KepalaSpi, RoleSlug::AuditorSpi],
        RequestItemInfected::class => [RoleSlug::PicUnit],
        RequestItemReviewed::class => [RoleSlug::PicUnit],
        RequestItemsEscalated::class => [RoleSlug::DewanPengawas, RoleSlug::KepalaSpi],
        RequestItemUploaded::class => [RoleSlug::DewanPengawas, RoleSlug::KepalaSpi, RoleSlug::AuditorSpi],
        RestoreTestCompleted::class => [RoleSlug::DewanPengawas, RoleSlug::SuperAdmin],
        SensitiveActionAlert::class => [RoleSlug::DewanPengawas, RoleSlug::KepalaSpi, RoleSlug::AuditorSpi],
        ShareUpdated::class => [RoleSlug::DewanPengawas, RoleSlug::KepalaSpi, RoleSlug::AuditorSpi, RoleSlug::PicUnit, RoleSlug::PengurusYayasan, RoleSlug::PeninjauTamu],
    ];

    /**
     * Notifikasi untuk PIC Unit tentang permintaan dokumen: hanya untuk PIC unit permintaan itu.
     *
     * @var list<class-string>
     */
    private const array UnitScoped = [
        DocumentRequestDueDateChanged::class,
        DocumentRequestDueSoon::class,
        DocumentRequestDueToday::class,
        DocumentRequestReceived::class,
        RequestItemCorrectionDue::class,
        RequestItemInfected::class,
        RequestItemReviewed::class,
    ];

    /**
     * Notifikasi pengguna yang tidak lagi berhak diterimanya. Jenis yang tidak dikenal (kelasnya sudah dihapus) ikut
     * dianggap usang.
     *
     * @return Collection<int, DatabaseNotification>
     */
    public function of(User $user): Collection
    {
        $user->loadMissing('roles');

        return $user->notifications()->get()->reject(fn (DatabaseNotification $notification): bool => $this->isEligible($user, $notification))->values();
    }

    /**
     * Menghapus notifikasi usang pengguna dan mengembalikan jumlahnya (bukan isinya) untuk rincian log audit.
     */
    public function remove(User $user): int
    {
        $stale = $this->of($user);

        if ($stale->isEmpty()) {
            return 0;
        }

        return DatabaseNotification::query()->whereKey($stale->modelKeys())->delete();
    }

    private function isEligible(User $user, DatabaseNotification $notification): bool
    {
        $roles = self::EligibleRoles[$notification->type] ?? [];

        if (! $this->hasAnyRole($user, $roles)) {
            return false;
        }

        return match (true) {
            $notification->type === ApprovalRequestUpdated::class => $this->hasAnyRole($user, $this->approvalRoles($notification->data['approval_request_id'] ?? null)),
            $notification->type === ShareUpdated::class => $this->isShareParty($user, $notification->data['share_id'] ?? null),
            in_array($notification->type, self::UnitScoped, true) => $user->unit_id !== null
                && DocumentRequest::query()->whereKey($notification->data['document_request_id'] ?? null)->where('unit_id', $user->unit_id)->exists(),
            default => true,
        };
    }

    /**
     * Pengaju dan penyetuju tiap jenis pengajuan: perubahan sistem oleh Super Admin, buka kunci oleh Kepala SPI, hapus
     * berkas oleh tim SPI; semuanya diputuskan Dewan Pengawas.
     *
     * @return list<RoleSlug>
     */
    private function approvalRoles(?int $approvalRequestId): array
    {
        $type = ApprovalRequest::query()->whereKey($approvalRequestId)->value('type');
        $type = $type instanceof ApprovalType ? $type : ApprovalType::tryFrom((string) $type);

        return match (true) {
            $type === null => [RoleSlug::DewanPengawas],
            $type->isSystemChange() => [RoleSlug::SuperAdmin, RoleSlug::DewanPengawas],
            $type === ApprovalType::BukaKunciPenugasan => [RoleSlug::KepalaSpi, RoleSlug::DewanPengawas],
            default => [RoleSlug::KepalaSpi, RoleSlug::AuditorSpi, RoleSlug::DewanPengawas],
        };
    }

    /**
     * Dewan Pengawas menyetujui berbagi Rahasia; selain itu hanya pembagi dan penerima share yang sekarang.
     */
    private function isShareParty(User $user, ?int $shareId): bool
    {
        if ($user->holdsRole(RoleSlug::DewanPengawas)) {
            return true;
        }

        $share = Share::query()->find($shareId);

        return $share !== null && ($share->shared_by === $user->id || $share->recipients()->contains($user));
    }

    /**
     * @param  list<RoleSlug>|null  $roles
     */
    private function hasAnyRole(User $user, ?array $roles): bool
    {
        return collect($roles ?? [])->contains(fn (RoleSlug $role): bool => $user->holdsRole($role));
    }
}
