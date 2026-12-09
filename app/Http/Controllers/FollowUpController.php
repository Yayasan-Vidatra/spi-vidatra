<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\EscalationStatus;
use App\Enums\FollowUpType;
use App\Http\Requests\CompleteFollowUpRequest;
use App\Http\Requests\StoreFollowUpRequest;
use App\Http\Requests\UpdateFollowUpRequest;
use App\Models\Assignment;
use App\Models\FollowUp;
use App\Models\User;
use App\Notifications\FollowUpEscalationResolved;
use App\Services\AuditLogger;
use App\Services\EscalationRecipients;
use App\Services\WorkingCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;

/**
 * Tindak lanjut bertenggat Piagam di H-04 (F-21, keputusan Langkah 5): Kepala SPI mencatat tanggal penyampaian, sistem
 * menghitung tenggat, dan Kepala SPI mengubah tanggal (alasan wajib) atau menandai selesai. Eskalasi yang terbuka
 * selesai saat tindak lanjut selesai atau tanggal baru membuat tenggatnya belum lewat.
 */
class FollowUpController extends Controller
{
    public function __construct(private AuditLogger $auditLogger, private WorkingCalendar $calendar, private EscalationRecipients $recipients) {}

    public function store(StoreFollowUpRequest $request, Assignment $assignment): RedirectResponse
    {
        $followUp = (new FollowUp)->forceFill([
            'assignment_id' => $assignment->id,
            'type' => $request->enum('type', FollowUpType::class),
            'title' => $request->validated('title'),
            'delivered_on' => $request->validated('delivered_on'),
            'created_by' => $request->user()->id,
        ]);
        $followUp->due_on = $followUp->type->dueOn($followUp->delivered_on, $this->calendar);

        DB::transaction(function () use ($followUp): void {
            $followUp->save();

            $this->auditLogger->record(AuditAction::FollowUpRecorded, $followUp, [
                'type' => $followUp->type->value,
                'title' => $followUp->title,
                'delivered_on' => $followUp->delivered_on->toDateString(),
                'due_on' => $followUp->due_on->toDateString(),
            ]);
        });

        Inertia::flash('success', "{$followUp->label()} dicatat. Tenggat {$followUp->due_on->locale('id')->translatedFormat('j F Y')}.");

        return back();
    }

    public function update(UpdateFollowUpRequest $request, Assignment $assignment, FollowUp $followUp): RedirectResponse
    {
        $before = ['title' => $followUp->title, 'delivered_on' => $followUp->delivered_on->toDateString(), 'due_on' => $followUp->due_on->toDateString()];
        $followUp->forceFill([
            'title' => $request->validated('title'),
            'delivered_on' => $request->validated('delivered_on'),
        ]);
        $followUp->due_on = $followUp->type->dueOn($followUp->delivered_on, $this->calendar);

        $isResolved = DB::transaction(function () use ($request, $followUp, $before): bool {
            $followUp->save();

            $this->auditLogger->record(AuditAction::FollowUpDateChanged, $followUp, [
                'from' => $before,
                'to' => ['title' => $followUp->title, 'delivered_on' => $followUp->delivered_on->toDateString(), 'due_on' => $followUp->due_on->toDateString()],
                'reason' => $request->validated('reason'),
            ]);

            return $followUp->due_on->toDateString() >= CarbonImmutable::now(config('app.business_timezone'))->toDateString()
                && $this->resolveEscalation($followUp, $request->user(), 'tanggal diubah');
        });

        $this->notifyResolved($isResolved, $followUp, $request->user());

        Inertia::flash('success', "Tanggal diubah. Tenggat baru {$followUp->due_on->locale('id')->translatedFormat('j F Y')}.");

        return back();
    }

    public function complete(CompleteFollowUpRequest $request, Assignment $assignment, FollowUp $followUp): RedirectResponse
    {
        $isResolved = DB::transaction(function () use ($request, $followUp): bool {
            $followUp->forceFill([
                'completed_on' => $request->validated('completed_on'),
                'completed_by' => $request->user()->id,
            ])->save();

            $this->auditLogger->record(AuditAction::FollowUpCompleted, $followUp, [
                'completed_on' => $followUp->completed_on->toDateString(),
                'due_on' => $followUp->due_on->toDateString(),
            ]);

            return $this->resolveEscalation($followUp, $request->user(), 'selesai');
        });

        $this->notifyResolved($isResolved, $followUp, $request->user());

        Inertia::flash('success', "{$followUp->label()} ditandai selesai.");

        return back();
    }

    /**
     * Eskalasi yang masih Diteruskan tidak lagi menjadi hambatan di dasbor Dewan Pengawas (UC-17 langkah 3).
     */
    private function resolveEscalation(FollowUp $followUp, User $user, string $cause): bool
    {
        $escalation = $followUp->escalation()->where('status', EscalationStatus::Diteruskan)->lockForUpdate()->first();

        if ($escalation === null) {
            return false;
        }

        $escalation->forceFill(['status' => EscalationStatus::Selesai, 'resolved_at' => now()])->save();

        $this->auditLogger->record(AuditAction::FollowUpEscalationResolved, $followUp, [
            'escalation_id' => $escalation->id,
            'cause' => $cause,
            'escalated_at' => $escalation->escalated_at->toIso8601String(),
        ], $user);

        return true;
    }

    /**
     * Dewan Pengawas dan tim SPI diberi tahu bahwa eskalasi selesai; pelakunya sendiri tidak.
     */
    private function notifyResolved(bool $isResolved, FollowUp $followUp, User $actor): void
    {
        if (! $isResolved) {
            return;
        }

        $followUp->loadMissing('assignment.unit');

        Notification::send(
            $this->recipients->withAssignmentTeam($followUp->assignment)->reject(fn (User $user): bool => $user->is($actor)),
            new FollowUpEscalationResolved($followUp),
        );
    }
}
