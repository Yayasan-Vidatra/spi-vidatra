<?php

namespace App\Http\Middleware;

use App\Enums\RoleSlug;
use App\Models\ActiveSession;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\Folder;
use App\Models\RequestBatch;
use App\Models\Role;
use App\Models\Share;
use App\Models\UnitDivision;
use App\Services\DashboardSections;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function __construct(private DashboardSections $sections) {}

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        // Sebelum 2FA terverifikasi, pernyataan kerahasiaan disetujui, dan pemegang dua peran memilih perannya, halaman hanya
        // menampilkan nama aplikasi dan tombol Keluar: tanpa navigasi, identitas, atau jumlah notifikasi.
        if ($user === null || ! EnsureTwoFactorIsVerified::isSatisfied($request) || ! $user->hasAcceptedConfidentialityStatement() || $user->mustChooseRole()) {
            return [
                ...parent::share($request),
                'auth' => ['user' => null, 'isSignedIn' => $user !== null, 'can' => []],
            ];
        }

        return [
            ...parent::share($request),
            'auth' => [
                'isSignedIn' => true,
                'user' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->activeRoleName(),
                    // Hanya untuk pemegang dua peran: pilihan di menu akun dan penanda peran aktif di bilah atas (US-56).
                    'roles' => $user->holdsMultipleRoles()
                        ? $user->orderedRoles()->map(fn (Role $role): array => ['slug' => $role->slug->value, 'name' => $role->name, 'is_active' => $user->hasRole($role->slug)])->all()
                        : [],
                    'unread_notification_count' => $user->unreadNotifications()->count(),
                    // Penanda di menu Permintaan Dokumen: yang menunggu diperiksa auditor ini.
                    'awaiting_review_count' => $user->hasRole(RoleSlug::AuditorSpi) ? $this->sections->awaitingReviewCount($user) : 0,
                ],
                'can' => [
                    'viewAssignments' => $user->can('viewAny', Assignment::class),
                    'viewGeneralFolders' => $user->can('viewAnyGeneral', Folder::class),
                    'searchFiles' => $user->can('viewAny', File::class),
                    // Isi tombol "Baru".
                    'createDocumentRequests' => $user->can('create', RequestBatch::class),
                    'createAssignments' => $user->can('create', Assignment::class),
                    'viewDocumentRequests' => $user->can('viewAny', RequestBatch::class),
                    'viewAssignmentReports' => $user->can('viewReportList', Assignment::class),
                    'viewSharedWithMe' => $user->can('viewSharedWithMe', Share::class),
                    'viewApprovals' => $user->can('viewApprovals', Share::class),
                    'viewAuditLog' => $user->can('viewAny', AuditLog::class),
                    'manageDivisions' => $user->can('manage', UnitDivision::class),
                    'viewActiveSessions' => $user->can('viewAny', ActiveSession::class),
                ],
            ],
        ];
    }
}
