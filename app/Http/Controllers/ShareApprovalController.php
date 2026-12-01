<?php

namespace App\Http\Controllers;

use App\Actions\DecideShare;
use App\Enums\ShareStatus;
use App\Http\Requests\DecideShareRequest;
use App\Models\Folder;
use App\Models\Share;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H-09 Persetujuan (US-20, UC-10): antrean pengajuan berbagi Rahasia ke luar tim SPI untuk Dewan Pengawas, diputuskan
 * dengan kode 2FA. Perubahan peran dan reset 2FA menyusul di US-22.
 */
class ShareApprovalController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewApprovals', Share::class);

        $user = $request->user();

        $shares = Share::query()
            ->where('status', ShareStatus::Menunggu)
            ->whereDate('expires_on', '>=', Share::today())
            ->with(['shareable', 'recipientUser', 'recipientUnit', 'sharer.roles'])
            ->oldest('id')
            ->get();

        return Inertia::render('Persetujuan/Index', [
            'shares' => $shares->map(fn (Share $share): array => [
                'id' => $share->id,
                'object' => $share->shareableName(),
                'classification_label' => $share->shareable->classification->label(),
                'assignment_code' => $share->assignment()?->code,
                'is_folder' => $share->shareable instanceof Folder,
                'recipient' => $share->recipientLabel(),
                'permission_label' => $share->permission->label(),
                'expires_on' => $share->expires_on->toDateString(),
                'shared_by' => $share->sharer->name,
                'requested_at' => $share->created_at->toIso8601String(),
                'can_decide' => $user->can('decide', $share),
                'needs_substitute_reason' => $share->needsSubstituteReason($user),
            ])->values(),
        ]);
    }

    public function store(DecideShareRequest $request, Share $share, DecideShare $decideShare): RedirectResponse
    {
        $decideShare->handle($request->user(), $share, $request->approves(), $request->validated('reason'));

        Inertia::flash('success', $request->approves()
            ? "Pengajuan disetujui. {$share->recipientLabel()} kini bisa membaca {$share->shareableName()}."
            : 'Pengajuan ditolak. Pengaju diberi tahu beserta alasannya.');

        return redirect()->route('persetujuan.index');
    }
}
