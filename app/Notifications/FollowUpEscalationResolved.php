<?php

namespace App\Notifications;

use App\Models\FollowUp;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Eskalasi tindak lanjut Piagam selesai (F-21, UC-17 langkah 3), karena tindak lanjut ditandai selesai atau tanggalnya
 * diubah sehingga tenggat baru belum lewat. Ke Dewan Pengawas dan tim SPI penugasan. Untuk sementara hanya disimpan di
 * basis data; surel di Langkah 5b (US-30).
 */
class FollowUpEscalationResolved extends Notification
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
     * @return array{follow_up_id: int, assignment_id: int, message: string}
     */
    public function toArray(object $notifiable): array
    {
        $followUp = $this->followUp;
        $cause = $followUp->isCompleted()
            ? 'ditandai selesai pada '.$followUp->completed_on->locale('id')->translatedFormat('j F Y')
            : 'tanggalnya diubah; tenggat baru '.$followUp->due_on->locale('id')->translatedFormat('j F Y');

        return [
            'follow_up_id' => $followUp->id,
            'assignment_id' => $followUp->assignment_id,
            'message' => sprintf(
                'Eskalasi tindak lanjut selesai. %s (penugasan %s, %s) %s.',
                $followUp->label(),
                $followUp->assignment->code,
                $followUp->assignment->unit->name,
                $cause,
            ),
        ];
    }
}
