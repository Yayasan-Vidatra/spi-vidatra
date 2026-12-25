<?php

namespace App\Http\Controllers;

use App\Enums\RoleSlug;
use App\Http\Controllers\Concerns\RedirectsOutsideInertia;
use App\Models\User;
use App\Services\AuditLogStatus;
use App\Services\BackupStatus;
use App\Services\DashboardSections;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * H-03 Dasbor per peran (US-28, keputusan Langkah 5b). Semua peran melihat notifikasinya; bagian lain mengikuti peran:
 *
 * - Dewan Pengawas: eskalasi terbuka, pengajuan menunggu di H-09, penugasan aktif per unit, status rantai log dan
 *   salinan harian, berkas terbaru.
 * - Kepala SPI (termasuk peran ganda Kepala SPI + Auditor SPI): semua penugasan aktif dengan jumlah slot terlambat,
 *   tindak lanjut yang lewat atau mendekati tenggat, eskalasi terbuka, permintaan yang berjalan, berkas terbaru.
 * - Auditor SPI: penugasan tempat ia ditunjuk, slot yang menunggu diperiksa, slot terlambat, dokumen unit yang punya versi
 *   baru, permintaan yang berjalan, berkas terbaru.
 * - PIC Unit: permintaan dokumen terbuka untuk unitnya dan yang dibagikan kepadanya.
 * - Pengurus Yayasan dan Peninjau Tamu: yang dibagikan kepadanya.
 *
 * Super Admin dialihkan ke dasbor panel.
 */
class DashboardController extends Controller
{
    use RedirectsOutsideInertia;

    public function __construct(private DashboardSections $sections, private AuditLogStatus $auditLogStatus, private BackupStatus $backupStatus) {}

    public function show(Request $request): Response|SymfonyResponse
    {
        $user = $request->user();

        if ($user->hasRole(RoleSlug::SuperAdmin)) {
            return $this->redirectToUrl(Filament::getPanel('panel')->getUrl());
        }

        $today = CarbonImmutable::now(config('app.business_timezone'))->startOfDay();

        return Inertia::render('Dasbor', [
            'notifications' => $this->sections->notifications($user),
            ...$this->sectionsFor($user, $today),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sectionsFor(User $user, CarbonImmutable $today): array
    {
        return match (true) {
            $user->hasRole(RoleSlug::DewanPengawas) => [
                'escalations' => $this->sections->escalations(),
                'pendingApprovals' => $this->sections->pendingApprovals(),
                'assignmentsByUnit' => $this->sections->activeAssignmentsByUnit(),
                'logStatus' => [
                    'lastVerification' => $this->auditLogStatus->lastVerification(),
                    'dailyCopy' => $this->auditLogStatus->dailyCopy(),
                    'backup' => $this->backupStatus->summary(),
                    'url' => route('log-audit.index'),
                ],
                'latestFiles' => $this->sections->latestFiles($user),
            ],
            $user->hasRole(RoleSlug::KepalaSpi) => [
                'assignments' => $this->sections->activeAssignments($user, $today),
                'followUps' => $this->sections->followUps($today),
                'escalations' => $this->sections->escalations(),
                'activeRequests' => $this->sections->activeRequests($user),
                'latestFiles' => $this->sections->latestFiles($user),
            ],
            $user->hasRole(RoleSlug::AuditorSpi) => [
                'assignments' => $this->sections->activeAssignments($user, $today),
                'awaitingReview' => $this->sections->itemsAwaitingReview($user),
                'overdueItems' => $this->sections->overdueItems($user, $today),
                'outdatedLinks' => $this->sections->outdatedLinks($user),
                'activeRequests' => $this->sections->activeRequests($user),
                'latestFiles' => $this->sections->latestFiles($user),
            ],
            $user->hasRole(RoleSlug::PicUnit) => [
                'unitRequests' => $this->sections->unitRequests($user),
                'sharesReceived' => $this->sections->sharesReceived($user),
            ],
            default => [
                'sharesReceived' => $this->sections->sharesReceived($user),
            ],
        };
    }
}
