<?php

namespace App\Http\Controllers;

use App\Actions\DecideApprovalRequest;
use App\Enums\ApprovalType;
use App\Enums\ShareStatus;
use App\Http\Requests\DecisionRequest;
use App\Models\ApprovalRequest;
use App\Models\Folder;
use App\Models\Share;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H-09 Persetujuan: satu antrean Dewan Pengawas untuk berbagi Rahasia ke luar tim SPI (US-20) dan pengajuan lain
 * (US-22, Langkah 4a), semuanya diputuskan dengan kode 2FA. Pengajuan batal setelah 7 hari.
 */
class ApprovalController extends Controller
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

        $approvalRequests = ApprovalRequest::query()
            ->awaitingDecision()
            ->with(['subject', 'requester.roles'])
            ->oldest('id')
            ->get();

        return Inertia::render('Persetujuan/Index', [
            'requests' => $approvalRequests->map(fn (ApprovalRequest $approvalRequest): array => [
                'id' => $approvalRequest->id,
                'type' => $approvalRequest->type->value,
                'type_label' => $approvalRequest->type->label(),
                'summary' => $approvalRequest->summary(),
                'details' => $this->details($approvalRequest),
                'reason' => $approvalRequest->reason,
                'requested_by' => $approvalRequest->requester->name,
                'requested_at' => $approvalRequest->created_at->toIso8601String(),
                'expires_at' => $approvalRequest->expires_at->toIso8601String(),
                'can_decide' => $user->can('decide', $approvalRequest),
                'needs_substitute_reason' => $approvalRequest->needsSubstituteReason($user),
            ])->values(),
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

    public function store(DecisionRequest $request, ApprovalRequest $approvalRequest, DecideApprovalRequest $decideApprovalRequest): RedirectResponse
    {
        $decideApprovalRequest->handle($request->user(), $approvalRequest, $request->approves(), $request->validated('reason'));

        Inertia::flash('success', $request->approves()
            ? "Pengajuan {$approvalRequest->summary()} disetujui dan langsung berlaku."
            : 'Pengajuan ditolak. Pengaju diberi tahu beserta alasannya.');

        return redirect()->route('persetujuan.index');
    }

    /**
     * Rincian yang perlu dilihat penyetuju, misalnya peran baru yang diajukan.
     */
    private function details(ApprovalRequest $approvalRequest): ?string
    {
        if ($approvalRequest->type !== ApprovalType::PerubahanPeran) {
            return null;
        }

        $payload = $approvalRequest->payload;
        $unit = isset($payload['unit_id']) ? Unit::query()->find($payload['unit_id'])?->name : null;

        return 'Peran baru: '.implode(' + ', $payload['roles']).($payload['is_chair'] ? ' (Ketua)' : '').($unit === null ? '' : ", unit {$unit}");
    }
}
