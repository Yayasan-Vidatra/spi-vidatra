<?php

namespace App\Http\Controllers;

use App\Actions\DecideShare;
use App\Http\Requests\DecisionRequest;
use App\Models\Share;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Keputusan Dewan Pengawas atas pengajuan berbagi Rahasia ke luar tim SPI (US-20, UC-10) di H-09, dengan kode 2FA.
 */
class ShareApprovalController extends Controller
{
    public function store(DecisionRequest $request, Share $share, DecideShare $decideShare): RedirectResponse
    {
        $decideShare->handle($request->user(), $share, $request->approves(), $request->validated('reason'));

        Inertia::flash('success', $request->approves()
            ? "Pengajuan disetujui. {$share->recipientLabel()} kini bisa membaca {$share->shareableName()}."
            : 'Pengajuan ditolak. Pengaju diberi tahu beserta alasannya.');

        return redirect()->route('persetujuan.index');
    }
}
