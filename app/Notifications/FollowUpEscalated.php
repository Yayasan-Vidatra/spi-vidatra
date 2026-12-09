<?php

namespace App\Notifications;

use App\Models\FollowUp;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Eskalasi tenggat tindak lanjut Piagam (F-21, UC-17) ke Dewan Pengawas dan Kepala SPI. Untuk sementara hanya disimpan
 * di basis data; surel di Langkah 5b (US-30).
 */
class FollowUpEscalated extends Notification
{
    use Queueable;

    public function __construct(public FollowUp $followUp) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{follow_up_id: int, assignment_id: int, due_on: string, message: string}
     */
    public function toArray(object $notifiable): array
    {
        $followUp = $this->followUp;

        return [
            'follow_up_id' => $followUp->id,
            'assignment_id' => $followUp->assignment_id,
            'due_on' => $followUp->due_on->toDateString(),
            'message' => sprintf(
                'Eskalasi tenggat Piagam: %s (penugasan %s, %s) belum selesai sampai tenggat %s (%s sejak %s).',
                $followUp->label(),
                $followUp->assignment->code,
                $followUp->assignment->unit->name,
                $followUp->due_on->locale('id')->translatedFormat('j F Y'),
                $followUp->type->termLabel(),
                mb_strtolower($followUp->type->deliveredLabel()).' '.$followUp->delivered_on->locale('id')->translatedFormat('j F Y'),
            ),
        ];
    }
}
