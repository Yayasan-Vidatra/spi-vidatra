<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Controllers\Concerns\RedirectsOutsideInertia;
use App\Http\Middleware\ApplyActiveRole;
use App\Http\Requests\ChooseActiveRoleRequest;
use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * H-20 Pilih Peran untuk pemegang dua peran: setelah masuk (US-55) dan saat mengganti peran (US-56).
 */
class ActiveRoleController extends Controller
{
    use RedirectsOutsideInertia;

    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->holdsMultipleRoles()) {
            return redirect()->route('dasbor');
        }

        return Inertia::render('Keamanan/PilihPeran', [
            'roles' => $user->orderedRoles()->map(fn (Role $role): array => [
                'slug' => $role->slug->value,
                'name' => $role->name,
                'is_active' => $role->slug === $user->activeRole(),
            ])->values(),
        ]);
    }

    /**
     * Pilihan pertama di sesi ini melanjutkan ke halaman yang dituju sebelum masuk; pergantian peran selalu ke Dasbor.
     */
    public function store(ChooseActiveRoleRequest $request, AuditLogger $auditLogger): SymfonyResponse
    {
        $user = $request->user();
        $previousRole = $user->activeRole();
        $role = $request->role();

        if ($role === $previousRole) {
            return redirect()->route('dasbor');
        }

        $user->useRole($role);
        $auditLogger->record(AuditAction::ActiveRoleChosen, $user, ['from' => $previousRole?->value, 'to' => $role->value]);
        $request->session()->put(ApplyActiveRole::SessionKey, $role->value);

        if ($previousRole === null) {
            return $this->redirectToIntended($request);
        }

        $request->session()->forget('url.intended');
        Inertia::flash('success', "Anda sekarang bekerja sebagai {$user->activeRoleName()}.");

        return redirect()->route('dasbor');
    }
}
