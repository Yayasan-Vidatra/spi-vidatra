<?php

namespace App\Http\Middleware;

use App\Enums\RoleSlug;
use App\Models\ActiveSession;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\Folder;
use App\Models\Role;
use App\Models\Share;
use App\Models\UnitDivision;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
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

        // Sebelum 2FA terverifikasi dan pernyataan kerahasiaan disetujui, halaman hanya menampilkan nama aplikasi dan
        // tombol Keluar: tanpa navigasi, identitas, atau jumlah notifikasi.
        if ($user === null || ! EnsureTwoFactorIsVerified::isSatisfied($request) || ! $user->hasAcceptedConfidentialityStatement()) {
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
                    'role' => $user->roles->sortBy(fn (Role $role): int => array_search($role->slug, RoleSlug::cases(), true))->pluck('name')->implode(', '),
                    'unread_notification_count' => $user->unreadNotifications()->count(),
                ],
                'can' => [
                    'viewAssignments' => $user->can('viewAny', Assignment::class),
                    'viewGeneralFolders' => $user->can('viewAnyGeneral', Folder::class),
                    'searchFiles' => $user->can('viewAny', File::class),
                    'viewUnitRequests' => $user->can('viewAnyForUnit', DocumentRequest::class),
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
