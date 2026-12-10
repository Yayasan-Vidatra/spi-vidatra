<?php

namespace App\Notifications;

use App\Models\FollowUp;
use App\Notifications\Concerns\MailsInAppMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

/**
 * Eskalasi tindak lanjut Piagam selesai (F-21, UC-17 langkah 3), karena tindak lanjut ditandai selesai atau tanggalnya
 * diubah sehingga tenggat baru belum lewat. Ke Dewan Pengawas dan tim SPI penugasan. Juga dikirim lewat surel (US-30).
 */
class FollowUpEscalationResolved extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    public function __construct(public FollowUp $followUp) {}

    protected function mailSubject(): string
    {
        return 'Eskalasi tindak lanjut selesai';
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
