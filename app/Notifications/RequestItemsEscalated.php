<?php

namespace App\Notifications;

use App\Models\DocumentRequest;
use App\Models\RequestItem;
use App\Notifications\Concerns\MailsInAppMessage;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * Eskalasi tenggat Piagam (F-21, UC-17): slot permintaan yang belum Diterima 10 hari kerja setelah tenggat,
 * dikirim ke Dewan Pengawas dan Kepala SPI, satu notifikasi per permintaan dan tenggat per pemeriksaan. Tiap slot memuat
 * statusnya dan di pihak mana ia tertahan. Tanpa slot, yang dieskalasi adalah unit yang belum ditandai selesai (US-47).
 * Juga dikirim lewat surel (US-30).
 */
class RequestItemsEscalated extends Notification implements ShouldQueueAfterCommit
{
    use MailsInAppMessage;
    use Queueable;

    /**
     * @param  Collection<int, RequestItem>  $items
     */
    public function __construct(public DocumentRequest $documentRequest, public Collection $items, public CarbonInterface $dueDate, public CarbonInterface $charterDeadline) {}

    /**
     * Ruang permintaan mewarisi label folder 02, sehingga bisa Rahasia.
     */
    protected function coversConfidential(): bool
    {
        return $this->documentRequest->folder->isWithinConfidential();
    }

    protected function mailSubject(): string
    {
        return 'Eskalasi tenggat permintaan dokumen';
    }

    /**
     * @return array{document_request_id: int, assignment_id: int|null, due_date: string, charter_deadline: string, items: list<array{request_item_id: int, name: string, status: string, status_label: string, hold_label: string}>, message: string}
     */
    public function toArray(object $notifiable): array
    {
        $documentRequest = $this->documentRequest;

        return [
            'document_request_id' => $documentRequest->id,
            'assignment_id' => $documentRequest->batch->assignment_id,
            'due_date' => $this->dueDate->toDateString(),
            'charter_deadline' => $this->charterDeadline->toDateString(),
            'items' => $this->items->map(fn (RequestItem $item): array => [
                'request_item_id' => $item->id,
                'name' => $item->name,
                'status' => $item->status->value,
                'status_label' => $item->status->label(),
                'hold_label' => $item->status->holdLabel(),
            ])->values()->all(),
            'message' => sprintf(
                'Eskalasi tenggat Piagam: permintaan "%s" ke %s belum dipenuhi 10 hari kerja setelah tenggat %s (batas %s). %s.',
                $documentRequest->batch->name,
                $documentRequest->unit->name,
                $this->dueDate->locale('id')->translatedFormat('j F Y'),
                $this->charterDeadline->locale('id')->translatedFormat('j F Y'),
                $this->items->isEmpty()
                    ? "Unit ini belum ditandai selesai ({$documentRequest->holdLabel()})"
                    : $this->items->count().' dokumen belum diterima: '.$this->items
                        ->map(fn (RequestItem $item): string => sprintf('"%s" (%s, %s)', $item->name, $item->status->label(), $item->status->holdLabel()))
                        ->implode('; '),
            ),
        ];
    }
}
