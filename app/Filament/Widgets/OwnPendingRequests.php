<?php

namespace App\Filament\Widgets;

use App\Models\ApprovalRequest;
use Filament\Widgets\Widget;

/**
 * Pengajuan Super Admin sendiri yang masih menunggu keputusan Dewan Pengawas di H-09 (US-28).
 */
class OwnPendingRequests extends Widget
{
    protected static ?int $sort = 2;

    protected string $view = 'filament.widgets.own-pending-requests';

    /**
     * @return list<array{id: int, summary: string, created_at: string, expires_at: string}>
     */
    public function requests(): array
    {
        return ApprovalRequest::query()
            ->awaitingDecision()
            ->where('requested_by', auth()->id())
            ->with('subject')
            ->oldest('id')
            ->get()
            ->map(fn (ApprovalRequest $approvalRequest): array => [
                'id' => $approvalRequest->id,
                'summary' => $approvalRequest->summary(),
                'created_at' => $approvalRequest->created_at->setTimezone(config('app.business_timezone'))->format('d-m-Y H:i'),
                'expires_at' => $approvalRequest->expires_at->setTimezone(config('app.business_timezone'))->format('d-m-Y H:i'),
            ])
            ->all();
    }
}
