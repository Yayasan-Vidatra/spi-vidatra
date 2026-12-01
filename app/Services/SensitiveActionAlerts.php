<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use App\Models\User;
use App\Notifications\SensitiveActionAlert;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

/**
 * Mengirim peringatan aksi sensitif (US-23) ke semua Dewan Pengawas, Kepala SPI, dan Auditor SPI yang aktif. Panggil
 * setelah aksinya tercatat di log audit.
 */
class SensitiveActionAlerts
{
    public function __construct(private Request $request) {}

    /**
     * @param  bool  $fromServer  true for console commands, which have no client IP
     * @param  int|null  $approvalRequestId  links the alert to H-09 for Dewan Pengawas
     */
    public function send(AuditAction $action, string $summary, ?User $actor = null, ?string $actorName = null, bool $fromServer = false, ?int $approvalRequestId = null): void
    {
        $recipients = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('slug', [RoleSlug::DewanPengawas, RoleSlug::KepalaSpi, RoleSlug::AuditorSpi]))
            ->get();

        $actor ??= $this->request->user();

        Notification::send($recipients, new SensitiveActionAlert(
            $action,
            $summary,
            $actorName ?? ($actor === null ? 'Sistem' : "{$actor->name} ({$actor->email})"),
            $fromServer ? null : $this->request->ip(),
            CarbonImmutable::now(),
            $approvalRequestId,
        ));
    }
}
