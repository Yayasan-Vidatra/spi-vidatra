<?php

namespace App\Http\Controllers;

use App\Http\Requests\RevokeSessionRequest;
use App\Models\ActiveSession;
use App\Models\User;
use App\Services\ActiveSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sesi Aktif untuk Dewan Pengawas (US-04); Super Admin memakai halaman yang sama di H-12 panel. Panel tetap khusus
 * Super Admin (keputusan Langkah 5).
 */
class ActiveSessionController extends Controller
{
    public function index(Request $request, ActiveSessions $activeSessions): Response
    {
        Gate::authorize('viewAny', ActiveSession::class);

        $currentSessionId = $request->session()->getId();

        return Inertia::render('SesiAktif/Index', [
            'users' => $activeSessions->usersQuery()->orderBy('name')->get()->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->roles->pluck('name')->implode(', '),
                'sessions' => $user->activeSessions->map(fn (ActiveSession $session): array => [
                    'key' => $session->publicKey(),
                    'device' => $session->deviceLabel(),
                    'user_agent' => $session->user_agent,
                    'ip_address' => $session->ip_address,
                    'last_activity' => $session->lastActivityAt()->toIso8601String(),
                    'is_current' => $session->id === $currentSessionId,
                ])->values(),
            ])->values(),
        ]);
    }

    public function destroy(RevokeSessionRequest $request, User $user, ActiveSessions $activeSessions): RedirectResponse
    {
        $count = $activeSessions->revoke($request->user(), $user, $request->validated('session_key'), $request->validated('reason'), $request->session()->getId());

        Inertia::flash('success', "{$count} sesi milik {$user->name} dicabut. Pencabutan tercatat di log dan diperingatkan ke Dewan Pengawas dan tim SPI.");

        return redirect()->route('sesi-aktif.index');
    }
}
