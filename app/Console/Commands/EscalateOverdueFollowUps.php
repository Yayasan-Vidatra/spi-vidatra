<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Enums\EscalationStatus;
use App\Enums\EscalationType;
use App\Models\Escalation;
use App\Models\FollowUp;
use App\Notifications\FollowUpEscalated;
use App\Services\AuditLogger;
use App\Services\EscalationRecipients;
use App\Services\WorkingCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Eskalasi tenggat tindak lanjut Piagam (F-21, KF-12, UC-17, keputusan Langkah 5): tindak lanjut yang belum ditandai
 * selesai sesudah tenggatnya lewat diteruskan ke Dewan Pengawas, dan Kepala SPI diberi tahu. Tetap berjalan untuk
 * penugasan yang sudah ditutup. Satu baris eskalasi per tindak lanjut (indeks unik); bila tanggalnya diubah sehingga
 * eskalasi selesai lalu tenggat baru juga lewat, baris yang sama dibuka lagi. Hanya berjalan di hari kerja.
 */
#[Signature('tindak-lanjut:eskalasi')]
#[Description('Meneruskan tindak lanjut yang melewati tenggat Piagam ke Dewan Pengawas')]
class EscalateOverdueFollowUps extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(WorkingCalendar $calendar, EscalationRecipients $recipients, AuditLogger $auditLogger): int
    {
        $today = CarbonImmutable::now(config('app.business_timezone'))->startOfDay();

        if (! $calendar->isWorkingDay($today)) {
            $this->info('Hari ini bukan hari kerja; eskalasi tidak dijalankan.');

            return self::SUCCESS;
        }

        $followUps = FollowUp::query()
            ->whereNull('completed_on')
            ->whereDate('due_on', '<', $today->toDateString())
            ->whereDoesntHave('escalation', fn ($query) => $query->where('status', EscalationStatus::Diteruskan))
            ->with(['assignment.unit', 'escalation'])
            ->orderBy('due_on')
            ->get();

        $users = $recipients->all();

        foreach ($followUps as $followUp) {
            DB::transaction(function () use ($followUp, $users, $auditLogger): void {
                $escalation = $followUp->escalation ?? (new Escalation)->forceFill([
                    'type' => EscalationType::TindakLanjut,
                    'subject_type' => $followUp->getMorphClass(),
                    'subject_id' => $followUp->id,
                ]);
                $escalation->forceFill([
                    'charter_deadline' => $followUp->due_on->toDateString(),
                    'escalated_at' => now(),
                    'status' => EscalationStatus::Diteruskan,
                    'resolved_at' => null,
                ])->save();

                $auditLogger->record(AuditAction::FollowUpEscalated, $followUp, [
                    'escalation_id' => $escalation->id,
                    'type' => $followUp->type->value,
                    'title' => $followUp->title,
                    'delivered_on' => $followUp->delivered_on->toDateString(),
                    'due_on' => $followUp->due_on->toDateString(),
                    'forwarded_to' => $users->modelKeys(),
                ]);
            });

            Notification::send($users, new FollowUpEscalated($followUp));
        }

        if ($followUps->isNotEmpty() && $users->isEmpty()) {
            Log::warning('Eskalasi tindak lanjut tercatat tetapi tidak ada Dewan Pengawas aktif yang menerimanya.', ['follow_up_ids' => $followUps->modelKeys()]);
        }

        $this->info("{$followUps->count()} tindak lanjut diteruskan ke Dewan Pengawas.");

        return self::SUCCESS;
    }
}
