<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Enums\ShareStatus;
use App\Models\Share;
use App\Models\User;
use App\Notifications\ShareUpdated;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Menyimpan share (UC-09). Berbagi isi Rahasia ke luar tim SPI berstatus Menunggu persetujuan Dewan Pengawas
 * (UC-10) dan semua anggota Dewan Pengawas selain pengaju diberi tahu; yang lain langsung Aktif dan penerimanya diberi
 * tahu.
 */
class CreateShare
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function handle(User $sharer, Share $share): Share
    {
        $share->forceFill([
            'status' => $share->coversConfidential() && $share->isForOutsideSpi() ? ShareStatus::Menunggu : ShareStatus::Aktif,
        ]);

        DB::transaction(function () use ($share): void {
            $share->save();

            $this->auditLogger->record(AuditAction::ShareCreated, $share, $share->auditProperties());
        });

        if ($share->status === ShareStatus::Aktif) {
            $this->notifyRecipients($share, $sharer);
        } else {
            Notification::send(
                User::query()->activeWithRole(RoleSlug::DewanPengawas)->whereKeyNot($sharer->id)->get(),
                new ShareUpdated($share, AuditAction::ShareCreated, "{$sharer->name} mengajukan berbagi {$share->shareableName()} (Rahasia) kepada {$share->recipientLabel()} sampai {$share->expires_on->format('d-m-Y')}. Menunggu persetujuan Dewan Pengawas."),
            );
        }

        return $share;
    }

    public function notifyRecipients(Share $share, User $sharer): void
    {
        Notification::send($share->recipients()->reject->is($sharer), new ShareUpdated(
            $share,
            AuditAction::ShareCreated,
            "{$sharer->name} membagikan {$share->shareableName()} kepada Anda dengan hak {$share->permission->label()}, berlaku sampai {$share->expires_on->format('d-m-Y')}.",
        ));
    }
}
