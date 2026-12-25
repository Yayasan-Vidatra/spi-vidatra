<?php

namespace App\Services\Reports;

use App\Enums\Classification;
use App\Enums\DocumentRequestStatus;
use App\Enums\EscalationStatus;
use App\Enums\RequestItemStatus;
use App\Models\DocumentRequest;
use App\Models\Escalation;
use App\Models\FileVersion;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use App\Models\UnitDivision;
use App\Models\User;
use App\Services\RequestProgress;
use Illuminate\Support\Collection;

/**
 * Laporan satu permintaan dokumen (US-58). Dipakai apa adanya di H-19 dan di PDF, jadi keduanya selalu sama. Isi yang tidak
 * boleh dibuka pembaca disaring di sini: dokumen dan ruang Rahasia hanya dihitung, tanpa nama (PRD r3 Bagian 5).
 *
 * @phpstan-type Cell array{text: string, notes: list<string>, tone: string|null, url: string|null}
 * @phpstan-type Table array{title: string|null, notes: list<string>, columns: list<string>, rows: list<list<Cell>>, empty: string|null}
 * @phpstan-type Report array{kind: string, title: string, has_confidential: bool, facts: list<array{label: string, value: string}>, totals: list<array{label: string, value: string}>, totals_note: string|null, progress?: array<string, int>, sections: list<array{title: string, tables: list<Table>}>}
 */
class RequestBatchReport
{
    public function __construct(private RequestProgress $progress) {}

    /**
     * @return Report
     */
    public function build(RequestBatch $batch, User $user): array
    {
        $this->load($batch);
        $rooms = $batch->documentRequests;
        $openRooms = $rooms->filter(fn (DocumentRequest $room): bool => $user->can('view', $room));
        $visibleItems = $openRooms->mapWithKeys(fn (DocumentRequest $room): array => [$room->id => $room->items
            ->filter(fn (RequestItem $item): bool => $item->file === null || $user->can('browse', $item->file))
            ->sortBy([
                fn (RequestItem $first, RequestItem $second): int => strcasecmp($first->division->name, $second->division->name),
                fn (RequestItem $first, RequestItem $second): int => [! $first->is_requested, $first->sort_order, $first->id] <=> [! $second->is_requested, $second->sort_order, $second->id],
            ])
            ->values()]);
        $hiddenCount = $rooms->sum(fn (DocumentRequest $room): int => $room->items->count() - ($visibleItems->get($room->id)?->count() ?? 0));
        $seesReviewers = $user->can('viewAsTeam', $batch);

        return [
            'kind' => 'Laporan Permintaan Dokumen',
            'title' => $batch->name,
            'has_confidential' => $openRooms->contains(fn (DocumentRequest $room): bool => $room->folder->classification === Classification::Rahasia)
                || $visibleItems->flatten(1)->contains(fn (RequestItem $item): bool => (bool) $item->file?->requiresEncryption()),
            'facts' => array_values(array_filter([
                ReportText::fact('Nama permintaan', $batch->name),
                $batch->description ? ReportText::fact('Keterangan', $batch->description) : null,
                ReportText::fact('Status', $batch->status->label().($batch->isReadOnly() ? ', baca saja karena penugasannya ditutup' : '')),
                ReportText::fact('Dibuat', ReportText::day($batch->created_at)." oleh {$batch->creator->name}"),
                ReportText::fact('Tenggat', ReportText::date($batch->due_date).($batch->isPastDue() && $batch->status === DocumentRequestStatus::Terbuka ? ' (sudah lewat)' : '')),
                ReportText::fact('Penugasan terkait', $batch->assignment === null ? 'Tidak ada' : $batch->assignment->code),
                ReportText::fact('Unit yang selesai', $this->progress->completedCount($rooms).' dari '.$rooms->count()),
            ])),
            'totals' => $this->totals($rooms),
            'totals_note' => $hiddenCount === 0 ? null : "Angka ini termasuk {$hiddenCount} dokumen Rahasia yang nama dan rinciannya tidak ditampilkan.",
            // Angka mentah untuk bilah kemajuan di layar; PDF memakai totals.
            'progress' => $this->progress->of($rooms),
            'sections' => [
                ['title' => 'Dokumen per unit', 'tables' => $rooms->map(fn (DocumentRequest $room): array => $this->roomTable($room, $visibleItems->get($room->id), $seesReviewers))->values()->all()],
                ['title' => 'Keterlambatan', 'tables' => [$this->latenessTable($rooms, $openRooms, $visibleItems)]],
                ['title' => 'Eskalasi ke Dewan Pengawas', 'tables' => [$this->escalationTable($rooms, $openRooms, $visibleItems)]],
                ['title' => 'Orang yang terlibat', 'tables' => [$this->peopleTable($batch, $openRooms, $visibleItems, $seesReviewers)]],
            ],
        ];
    }

    /**
     * Semua ruang dan dokumennya, termasuk yang Rahasia; penyaringannya di build().
     */
    public function load(RequestBatch $batch): void
    {
        $batch->load([
            'assignment.members',
            'creator',
            'documentRequests' => fn ($rooms) => $rooms->orderBy('unit_id')->with([
                'unit',
                'folder',
                'divisions',
                'escalations',
                'items' => fn ($items) => $items->current()->with(['division', 'reviewer', 'escalations', 'file.folder.parent', 'file.currentVersion.uploader', 'file.versions.uploader']),
            ]),
        ]);

        foreach ($batch->documentRequests as $room) {
            $room->setRelation('batch', $batch);

            foreach ($room->items as $item) {
                $item->setRelation('documentRequest', $room);
                $item->file?->folder->setRelation('documentRequest', $room);
            }
        }
    }

    /**
     * Angka yang sama dengan kartu di H-17, untuk semua unit.
     *
     * @param  Collection<int, DocumentRequest>  $rooms
     * @return list<array{label: string, value: string}>
     */
    public function totals(Collection $rooms): array
    {
        $progress = $this->progress->of($rooms);

        return [
            ReportText::fact('Diminta', $progress['requested']),
            ReportText::fact('Diterima', $progress['accepted']),
            ReportText::fact('Menunggu diperiksa', $progress['awaiting_review']),
            ReportText::fact('Perlu perbaikan', $progress['needs_fix']),
            ReportText::fact('Belum diunggah', $progress['not_uploaded']),
            ReportText::fact('Terlambat', $progress['overdue']),
            ReportText::fact('Di luar daftar', $rooms->sum(fn (DocumentRequest $room): int => $room->items->where('is_requested', false)->count())),
        ];
    }

    /**
     * @param  Collection<int, RequestItem>|null  $items  null bila ruangnya Rahasia dan tidak boleh dibuka
     * @return Table
     */
    private function roomTable(DocumentRequest $room, ?Collection $items, bool $seesReviewers): array
    {
        if ($items === null) {
            return [
                'title' => $room->unit->name,
                'notes' => ["Isi unit ini Rahasia: {$room->items->count()} dokumen, tidak ditampilkan."],
                'columns' => [],
                'rows' => [],
                'empty' => null,
            ];
        }

        $hiddenCount = $room->items->count() - $items->count();

        return [
            'title' => $room->unit->name,
            'notes' => array_values(array_filter([
                "{$room->status->label()} · Bidang yang diminta: ".$room->divisions->pluck('name')->sort()->implode(', '),
                $hiddenCount > 0 ? "{$hiddenCount} dokumen Rahasia tidak ditampilkan." : null,
            ])),
            'columns' => ['Dokumen', 'Bidang', 'Status', 'Versi', 'Diunggah', ...($seesReviewers ? ['Diperiksa'] : [])],
            'rows' => $items->map(fn (RequestItem $item): array => $this->itemRow($item, $seesReviewers))->all(),
            'empty' => 'Belum ada dokumen.',
        ];
    }

    /**
     * @return list<Cell>
     */
    private function itemRow(RequestItem $item, bool $seesReviewers): array
    {
        $version = $item->file?->currentVersion;
        $isOverdue = $item->isOverdue();

        return [
            ReportText::cell(self::documentName($item), [
                $item->is_requested ? null : 'Di luar daftar permintaan',
                $item->file?->requiresEncryption() ? 'Rahasia' : null,
            ]),
            ReportText::cell($item->division->name),
            ReportText::cell(
                $item->status->label(),
                [
                    $isOverdue ? 'Terlambat' : null,
                    $item->correction_due_date === null ? null : 'Tenggat perbaikan '.ReportText::date($item->correction_due_date),
                ],
                $isOverdue ? 'bahaya' : self::tone($item->status),
            ),
            ReportText::cell($version?->version_number),
            $version === null
                ? ReportText::cell(null)
                : ReportText::cell(ReportText::day($version->created_at), [$version->uploader->name, $item->isSubmittedLate() ? 'Diunggah terlambat' : null]),
            ...($seesReviewers ? [ReportText::cell(ReportText::day($item->reviewed_at), [$item->reviewer?->name])] : []),
        ];
    }

    /**
     * Unggahan di luar daftar memakai nama berkasnya, seperti di ruang unit.
     */
    private static function documentName(RequestItem $item): string
    {
        return $item->is_requested ? $item->name : $item->file->original_name;
    }

    private static function tone(RequestItemStatus $status): ?string
    {
        return match ($status) {
            RequestItemStatus::Diterima => 'sukses',
            RequestItemStatus::PerluPerbaikan => 'peringatan',
            default => null,
        };
    }

    /**
     * Dokumen yang tenggatnya lewat tanpa unggahan, dokumen yang diunggah sesudah tenggat, dan unit tanpa daftar dokumen yang
     * belum ditandai selesai.
     *
     * @param  Collection<int, DocumentRequest>  $rooms
     * @param  Collection<int, DocumentRequest>  $openRooms
     * @param  Collection<int, Collection<int, RequestItem>>  $visibleItems
     * @return Table
     */
    private function latenessTable(Collection $rooms, Collection $openRooms, Collection $visibleItems): array
    {
        $isLate = fn (RequestItem $item): bool => $item->isOverdue() || ($item->file !== null && $item->isSubmittedLate());
        $lateItems = $visibleItems->flatten(1)->filter($isLate);
        $hiddenCount = $rooms->flatMap->items->filter($isLate)->count() - $lateItems->count();
        $lateRooms = $openRooms->filter(fn (DocumentRequest $room): bool => $room->status === DocumentRequestStatus::Terbuka
            && $room->isPastDue()
            && $room->items->where('is_requested', true)->isEmpty());

        return [
            'title' => null,
            'notes' => $hiddenCount === 0 ? [] : ["{$hiddenCount} dokumen Rahasia yang terlambat tidak ditampilkan."],
            'columns' => ['Dokumen', 'Unit', 'Tenggat', 'Keterlambatan'],
            'rows' => [
                ...$lateItems->map(fn (RequestItem $item): array => [
                    ReportText::cell(self::documentName($item)),
                    ReportText::cell($item->documentRequest->unit->name, [$item->division->name]),
                    ReportText::cell(ReportText::date($item->dueDate()), [$item->correction_due_date === null ? null : 'Tenggat perbaikan']),
                    $item->isOverdue()
                        ? ReportText::cell('Belum diunggah, lewat '.ReportText::daysAfter($item->dueDate(), now()).' hari', tone: 'bahaya')
                        : ReportText::cell('Diunggah '.ReportText::daysAfter($item->dueDate(), $item->submitted_at).' hari setelah tenggat', tone: 'peringatan'),
                ])->values()->all(),
                ...$lateRooms->map(fn (DocumentRequest $room): array => [
                    ReportText::cell('Seluruh unit', ['Tanpa daftar dokumen']),
                    ReportText::cell($room->unit->name),
                    ReportText::cell(ReportText::date($room->due_date)),
                    ReportText::cell('Belum ditandai selesai, lewat '.ReportText::daysAfter($room->due_date, now()).' hari', tone: 'bahaya'),
                ])->values()->all(),
            ],
            'empty' => 'Tidak ada keterlambatan.',
        ];
    }

    /**
     * @param  Collection<int, DocumentRequest>  $rooms
     * @param  Collection<int, DocumentRequest>  $openRooms
     * @param  Collection<int, Collection<int, RequestItem>>  $visibleItems
     * @return Table
     */
    private function escalationTable(Collection $rooms, Collection $openRooms, Collection $visibleItems): array
    {
        $escalations = $openRooms
            ->flatMap(fn (DocumentRequest $room): array => $room->escalations->map(fn (Escalation $escalation): array => [$escalation, 'Seluruh unit', $room->unit->name])->all())
            ->concat($visibleItems->flatten(1)->flatMap(fn (RequestItem $item): array => $item->escalations
                ->map(fn (Escalation $escalation): array => [$escalation, self::documentName($item), $item->documentRequest->unit->name])->all()))
            ->sortBy(fn (array $row): int => $row[0]->id)
            ->values();
        $hiddenCount = $rooms->sum(fn (DocumentRequest $room): int => $room->escalations->count() + $room->items->sum(fn (RequestItem $item): int => $item->escalations->count())) - $escalations->count();

        return [
            'title' => null,
            'notes' => $hiddenCount === 0 ? [] : ["{$hiddenCount} eskalasi atas dokumen Rahasia tidak ditampilkan."],
            'columns' => ['Dokumen', 'Unit', 'Diteruskan', 'Status'],
            'rows' => $escalations->map(fn (array $row): array => [
                ReportText::cell($row[1]),
                ReportText::cell($row[2]),
                ReportText::cell(ReportText::day($row[0]->escalated_at), ['Batas Piagam '.ReportText::date($row[0]->charter_deadline)]),
                self::escalationStatus($row[0]),
            ])->all(),
            'empty' => 'Tidak ada eskalasi.',
        ];
    }

    /**
     * @return Cell
     */
    public static function escalationStatus(Escalation $escalation): array
    {
        return $escalation->status === EscalationStatus::Selesai
            ? ReportText::cell('Selesai '.ReportText::day($escalation->resolved_at), tone: 'sukses')
            : ReportText::cell($escalation->status->label(), tone: 'bahaya');
    }

    /**
     * Pembuat, PIC yang menangani bidangnya sekarang, pengunggah, dan pemeriksa. Pemeriksa hanya untuk tim SPI dan Dewan
     * Pengawas, sama seperti di H-17; orang di ruang Rahasia tidak ikut bila ruangnya tidak boleh dibuka.
     *
     * @param  Collection<int, DocumentRequest>  $openRooms
     * @param  Collection<int, Collection<int, RequestItem>>  $visibleItems
     * @return Table
     */
    private function peopleTable(RequestBatch $batch, Collection $openRooms, Collection $visibleItems, bool $seesReviewers): array
    {
        /** @var array<int, array{name: string, involvement: list<string>}> $people */
        $people = [];
        $add = function (User $user, string $involvement) use (&$people): void {
            $people[$user->id] ??= ['name' => $user->name, 'involvement' => []];
            $people[$user->id]['involvement'][] = $involvement;
        };

        $add($batch->creator, 'Membuat permintaan');

        foreach ($openRooms as $room) {
            foreach ($room->handlers() as $handler) {
                $divisions = $handler->representsWholeUnit() ? null : $handler->divisions->whereIn('id', $room->divisions->modelKeys())->map(fn (UnitDivision $division): string => $division->name)->implode(', ');
                $add($handler, $divisions === null ? "Mewakili {$room->unit->name}" : "PIC {$divisions}, {$room->unit->name}");
            }
        }

        $visibleItems->flatten(1)
            ->flatMap(fn (RequestItem $item): Collection => $item->file?->versions ?? collect())
            ->groupBy('uploaded_by')
            ->each(fn (Collection $versions) => $add($versions->first()->uploader, 'Mengunggah '.$versions->unique(fn (FileVersion $version): int => $version->file_id)->count().' dokumen'));

        if ($seesReviewers) {
            $visibleItems->flatten(1)
                ->filter(fn (RequestItem $item): bool => $item->reviewer !== null)
                ->groupBy('reviewed_by')
                ->each(fn (Collection $items) => $add($items->first()->reviewer, "Memeriksa {$items->count()} dokumen"));
        }

        return [
            'title' => null,
            'notes' => [],
            'columns' => ['Nama', 'Keterlibatan'],
            'rows' => array_map(fn (array $person): array => [
                ReportText::cell($person['name']),
                ReportText::cell(implode('; ', $person['involvement'])),
            ], array_values($people)),
            'empty' => null,
        ];
    }
}
