<?php

namespace App\Services\Reports;

use App\Enums\AssignmentStatus;
use App\Enums\Classification;
use App\Enums\DocumentRequestStatus;
use App\Enums\FolderPurpose;
use App\Models\Assignment;
use App\Models\AssignmentMember;
use App\Models\File;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\FollowUp;
use App\Models\RequestBatch;
use App\Models\User;
use App\Services\RequestProgress;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Laporan satu penugasan (US-59), dengan bentuk dan aturan Rahasia yang sama dengan RequestBatchReport: folder, berkas, dan
 * tautan yang tidak boleh dibuka pembaca hanya dihitung, tanpa nama.
 *
 * @phpstan-import-type Cell from RequestBatchReport
 * @phpstan-import-type Table from RequestBatchReport
 * @phpstan-import-type Report from RequestBatchReport
 */
class AssignmentReport
{
    public function __construct(private RequestProgress $progress, private RequestBatchReport $batchReport) {}

    /**
     * @return Report
     */
    public function build(Assignment $assignment, User $user): array
    {
        $assignment->load(['unit', 'teamLead', 'members.user', 'followUps.escalation']);
        $isTeam = $user->can('view', $assignment);
        $folders = $this->folders($assignment);
        [$visibleFolders, $hiddenFolders] = $folders->partition(fn (Folder $folder): bool => $isTeam ? $user->can('view', $folder) : ! $folder->isWithinConfidential());
        $contents = $visibleFolders->mapWithKeys(fn (Folder $folder): array => [$folder->id => $this->contents($folder, $user, $isTeam)]);
        $outputRoots = $folders->filter(fn (Folder $folder): bool => in_array($folder->template?->purpose, [FolderPurpose::KeluaranAudit, FolderPurpose::Laporan], true));
        [$outputFolders, $workFolders] = $visibleFolders->partition(fn (Folder $folder): bool => $outputRoots->contains(fn (Folder $root): bool => $folder->isSameOrDescendantOf($root)));
        $batches = $this->batches($assignment);
        [$visibleBatches, $hiddenBatches] = $batches->partition(fn (RequestBatch $batch): bool => $user->can('viewReport', $batch));
        $hiddenContents = $hiddenFolders->sum(fn (Folder $folder): int => $folder->files->count() + $folder->fileLinks->count());

        return [
            'kind' => 'Laporan Penugasan',
            'title' => $assignment->code,
            'has_confidential' => $visibleFolders->contains(fn (Folder $folder): bool => $folder->isWithinConfidential())
                || $contents->flatMap(fn (array $content): Collection => $content['files'])->contains(fn (File $file): bool => $file->classification === Classification::Rahasia)
                || $contents->flatMap(fn (array $content): Collection => $content['links'])->contains(fn (FileLink $link): bool => $link->file->requiresEncryption()),
            'facts' => array_values(array_filter([
                ReportText::fact('Kode', $assignment->code),
                ReportText::fact('Judul', $assignment->title),
                ReportText::fact('Unit', $assignment->unit->name),
                ReportText::fact('Tahun', $assignment->year),
                ReportText::fact('Status', $assignment->status === AssignmentStatus::Ditutup ? 'Ditutup '.ReportText::day($assignment->closed_at) : $assignment->status->label()),
                ReportText::fact('Mulai', ReportText::date($assignment->start_date)),
                $assignment->end_date === null ? null : ReportText::fact('Selesai', ReportText::date($assignment->end_date)),
                ReportText::fact('Ketua tim', $assignment->teamLead?->name),
            ])),
            'totals' => [
                ReportText::fact('Berkas', $folders->sum(fn (Folder $folder): int => $folder->files->count())),
                ReportText::fact('Tautan dokumen unit', $folders->sum(fn (Folder $folder): int => $folder->fileLinks->count())),
                ReportText::fact('Permintaan terkait', $batches->count()),
                ReportText::fact('Tindak lanjut selesai', $assignment->followUps->filter->isCompleted()->count().' dari '.$assignment->followUps->count()),
            ],
            'totals_note' => $this->hiddenNote($hiddenContents, $contents),
            'sections' => [
                ['title' => 'Tim', 'tables' => [$this->teamTable($assignment, $isTeam)]],
                ['title' => 'Berkas dan tautan per folder', 'tables' => $this->folderTables($workFolders, $contents)],
                ['title' => 'Permintaan dokumen terkait', 'tables' => [$this->requestTable($visibleBatches, $hiddenBatches->count())]],
                ['title' => 'Keluaran audit dan laporan', 'tables' => $this->outputTables($outputRoots, $outputFolders, $hiddenFolders, $contents)],
                ['title' => 'Tindak lanjut', 'tables' => [$this->followUpTable($assignment)]],
            ],
        ];
    }

    /**
     * Semua folder penugasan, termasuk yang diarsipkan, dengan induknya di memori dan urut seperti pohonnya.
     *
     * @return Collection<int, Folder>
     */
    private function folders(Assignment $assignment): Collection
    {
        $folders = $assignment->folders()
            ->with([
                'template',
                'files' => fn ($files) => $files->orderBy('original_name')->with('currentVersion.uploader'),
                'fileLinks' => fn ($links) => $links->orderBy('id')->with([
                    'creator',
                    'version',
                    'file.folder.parent.parent',
                    'file.folder.documentRequest' => fn ($rooms) => $rooms->with(['unit', 'folder', 'divisions', 'batch.assignment.members']),
                    'file.requestItem' => fn ($items) => $items->with(['division', 'acceptedVersion']),
                ]),
            ])
            ->get()
            ->keyBy('id');

        foreach ($folders as $folder) {
            $folder->setRelation('assignment', $assignment);
            $folder->setRelation('parent', $folders->get($folder->parent_id));
            $folder->files->each->setRelation('folder', $folder);
            $folder->fileLinks->each->setRelation('folder', $folder);
        }

        return $folders->sortBy(fn (Folder $folder): string => mb_strtolower($this->path($folder)), SORT_NATURAL)->values()->toBase();
    }

    private function path(Folder $folder): string
    {
        return ($folder->parent === null ? '' : $this->path($folder->parent).' / ').$folder->name;
    }

    /**
     * @return array{files: Collection<int, File>, links: Collection<int, FileLink>, hidden_files: int, hidden_links: int}
     */
    private function contents(Folder $folder, User $user, bool $isTeam): array
    {
        $files = $folder->files->filter(fn (File $file): bool => $isTeam ? $user->can('view', $file) : ! $file->requiresEncryption());
        $links = $folder->fileLinks->filter(fn (FileLink $link): bool => $user->can($isTeam ? 'view' : 'browse', $isTeam ? $link : $link->file));

        return [
            'files' => $files->values()->toBase(),
            'links' => $links->sortBy(fn (FileLink $link): string => mb_strtolower($link->file->requestItem->name))->values()->toBase(),
            'hidden_files' => $folder->files->count() - $files->count(),
            'hidden_links' => $folder->fileLinks->count() - $links->count(),
        ];
    }

    /**
     * @param  Collection<int, array{hidden_files: int, hidden_links: int}>  $contents
     */
    private function hiddenNote(int $hiddenContents, Collection $contents): ?string
    {
        $count = $hiddenContents + $contents->sum('hidden_files') + $contents->sum('hidden_links');

        return $count === 0 ? null : "Angka ini termasuk {$count} berkas atau tautan yang tidak boleh Anda buka, jadi namanya tidak ditampilkan.";
    }

    /**
     * @return Table
     */
    private function teamTable(Assignment $assignment, bool $seesAccess): array
    {
        return [
            'title' => null,
            'notes' => [],
            'columns' => ['Nama', 'Tugas', ...($seesAccess ? ['Akses Rahasia'] : [])],
            'rows' => $assignment->members
                ->sortBy(fn (AssignmentMember $member): array => [$member->user_id !== $assignment->team_lead_id, $member->user->name])
                ->map(fn (AssignmentMember $member): array => [
                    ReportText::cell($member->user->name),
                    ReportText::cell($member->user_id === $assignment->team_lead_id ? 'Ketua tim' : 'Auditor'),
                    ...($seesAccess ? [ReportText::cell($member->can_access_confidential ? 'Ya' : 'Tidak')] : []),
                ])
                ->values()
                ->all(),
            'empty' => 'Belum ada auditor yang ditunjuk.',
        ];
    }

    /**
     * Satu tabel per folder yang berisi; folder kosong cukup disebut namanya di akhir. 02 Permintaan Dokumen tidak ikut
     * disebut kosong, karena isinya permintaan dan punya bagiannya sendiri di laporan.
     *
     * @param  Collection<int, Folder>  $folders
     * @param  Collection<int, array{files: Collection<int, File>, links: Collection<int, FileLink>, hidden_files: int, hidden_links: int}>  $contents
     * @return list<Table>
     */
    private function folderTables(Collection $folders, Collection $contents): array
    {
        [$filled, $empty] = $folders->partition(fn (Folder $folder): bool => $folder->files->isNotEmpty() || $folder->fileLinks->isNotEmpty());
        $empty = $empty->reject(fn (Folder $folder): bool => $folder->template?->purpose === FolderPurpose::PermintaanDokumen);
        $tables = $filled->map(fn (Folder $folder): array => $this->folderTable($folder, $contents->get($folder->id)))->values()->all();

        if ($empty->isNotEmpty()) {
            $tables[] = [
                'title' => null,
                'notes' => ['Folder yang masih kosong: '.$empty->map(fn (Folder $folder): string => $this->path($folder))->implode('; ').'.'],
                'columns' => [],
                'rows' => [],
                'empty' => null,
            ];
        }

        return $tables;
    }

    /**
     * Isi 06 Daftar Keluaran Audit dan 07 Laporan beserta subfoldernya, juga bila masih kosong. Penugasan yang ditutup sebelum
     * r3 tidak punya folder 06.
     *
     * @param  Collection<int, Folder>  $roots
     * @param  Collection<int, Folder>  $folders
     * @param  Collection<int, Folder>  $hiddenFolders
     * @param  Collection<int, array{files: Collection<int, File>, links: Collection<int, FileLink>, hidden_files: int, hidden_links: int}>  $contents
     * @return list<Table>
     */
    private function outputTables(Collection $roots, Collection $folders, Collection $hiddenFolders, Collection $contents): array
    {
        $tables = $folders
            ->filter(fn (Folder $folder): bool => $roots->contains($folder) || $folder->files->isNotEmpty() || $folder->fileLinks->isNotEmpty())
            ->map(fn (Folder $folder): array => $this->folderTable($folder, $contents->get($folder->id)))
            ->values()
            ->all();
        $missing = [];

        foreach ([[FolderPurpose::KeluaranAudit, 'Daftar Keluaran Audit'], [FolderPurpose::Laporan, 'Laporan']] as [$purpose, $name]) {
            $root = $roots->first(fn (Folder $folder): bool => $folder->template->purpose === $purpose);

            if ($root === null) {
                $missing[] = "Penugasan ini tidak memiliki folder {$name}.";
            } elseif ($hiddenFolders->contains($root)) {
                $missing[] = "Folder {$name} Rahasia, jadi isinya tidak ditampilkan.";
            }
        }

        return $missing === [] ? $tables : [...$tables, ['title' => null, 'notes' => $missing, 'columns' => [], 'rows' => [], 'empty' => null]];
    }

    /**
     * @param  array{files: Collection<int, File>, links: Collection<int, FileLink>, hidden_files: int, hidden_links: int}  $content
     * @return Table
     */
    private function folderTable(Folder $folder, array $content): array
    {
        return [
            'title' => $this->path($folder),
            'notes' => array_values(array_filter([
                $folder->classification === Classification::Rahasia ? 'Folder Rahasia' : null,
                $folder->isArchived() ? 'Diarsipkan '.ReportText::day($folder->archived_at) : null,
                $content['hidden_files'] > 0 ? "{$content['hidden_files']} berkas Rahasia tidak ditampilkan." : null,
                $content['hidden_links'] > 0 ? "{$content['hidden_links']} tautan ke dokumen yang tidak boleh Anda buka tidak ditampilkan." : null,
            ])),
            'columns' => ['Nama', 'Jenis', 'Versi', 'Ditambahkan'],
            'rows' => [
                ...$content['files']->map(fn (File $file): array => [
                    ReportText::cell($file->original_name, [$file->classification === Classification::Rahasia ? 'Rahasia' : null]),
                    ReportText::cell('Berkas'),
                    ReportText::cell($file->currentVersion->version_number),
                    ReportText::cell(ReportText::day($file->currentVersion->created_at), [$file->currentVersion->uploader->name]),
                ])->all(),
                ...$content['links']->map(fn (FileLink $link): array => [
                    ReportText::cell($link->file->requestItem->name, [
                        "{$link->file->folder->documentRequest->unit->name} · {$link->file->requestItem->division->name}",
                        $link->file->requiresEncryption() ? 'Rahasia' : null,
                        $link->isDocumentReopened() ? 'Dokumennya sedang dibuka lagi untuk diperbaiki' : null,
                        ($newer = $link->newerAcceptedVersion()) === null ? null : "Ada versi {$newer->version_number} yang lebih baru",
                    ]),
                    ReportText::cell('Tautan'),
                    ReportText::cell($link->version->version_number),
                    ReportText::cell(ReportText::day($link->created_at), [$link->creator->name]),
                ])->all(),
            ],
            'empty' => $content['hidden_files'] + $content['hidden_links'] > 0 ? null : 'Belum ada berkas.',
        ];
    }

    /**
     * @return Collection<int, RequestBatch>
     */
    private function batches(Assignment $assignment): Collection
    {
        return RequestBatch::query()
            ->where('assignment_id', $assignment->id)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->each(function (RequestBatch $batch) use ($assignment): void {
                $this->batchReport->load($batch);
                $batch->setRelation('assignment', $assignment);
            })
            ->toBase();
    }

    /**
     * @param  Collection<int, RequestBatch>  $batches
     * @return Table
     */
    private function requestTable(Collection $batches, int $hiddenCount): array
    {
        return [
            'title' => null,
            'notes' => $hiddenCount === 0 ? [] : ["{$hiddenCount} permintaan Rahasia tidak ditampilkan."],
            'columns' => ['Permintaan', 'Tenggat', 'Status', 'Unit selesai', 'Dokumen diterima'],
            'rows' => $batches->map(function (RequestBatch $batch): array {
                $progress = $this->progress->of($batch->documentRequests);

                return [
                    ReportText::cell($batch->name, url: route('permintaan-dokumen.laporan', $batch)),
                    ReportText::cell(ReportText::date($batch->due_date)),
                    ReportText::cell($batch->status->label(), tone: $batch->status === DocumentRequestStatus::Selesai ? 'sukses' : null),
                    ReportText::cell($this->progress->completedCount($batch->documentRequests).' dari '.$batch->documentRequests->count()),
                    ReportText::cell("{$progress['accepted']} dari {$progress['requested']}", [$progress['overdue'] > 0 ? "{$progress['overdue']} terlambat" : null], $progress['overdue'] > 0 ? 'bahaya' : null),
                ];
            })->values()->all(),
            'empty' => $hiddenCount === 0 ? 'Belum ada permintaan dokumen.' : null,
        ];
    }

    /**
     * @return Table
     */
    private function followUpTable(Assignment $assignment): array
    {
        $today = CarbonImmutable::now(config('app.business_timezone'))->toDateString();

        return [
            'title' => null,
            'notes' => [],
            'columns' => ['Tindak lanjut', 'Disampaikan', 'Tenggat', 'Status', 'Eskalasi'],
            'rows' => $assignment->followUps
                ->sortBy([['due_on', 'asc'], ['id', 'asc']])
                ->map(fn (FollowUp $followUp): array => [
                    ReportText::cell($followUp->label()),
                    ReportText::cell(ReportText::date($followUp->delivered_on)),
                    ReportText::cell(ReportText::date($followUp->due_on)),
                    match (true) {
                        $followUp->isCompleted() => ReportText::cell('Selesai '.ReportText::date($followUp->completed_on), tone: 'sukses'),
                        $followUp->due_on->toDateString() < $today => ReportText::cell('Lewat '.ReportText::daysAfter($followUp->due_on, now()).' hari', tone: 'bahaya'),
                        default => ReportText::cell('Berjalan'),
                    },
                    $followUp->escalation === null ? ReportText::cell(null) : RequestBatchReport::escalationStatus($followUp->escalation),
                ])
                ->values()
                ->all(),
            'empty' => 'Belum ada tindak lanjut yang dicatat.',
        ];
    }
}
