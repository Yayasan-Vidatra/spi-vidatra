<?php

namespace App\Http\Controllers;

use App\Actions\CreateAssignment;
use App\Enums\ApprovalType;
use App\Enums\AssignmentStatus;
use App\Enums\Classification;
use App\Enums\EscalationStatus;
use App\Enums\FolderPurpose;
use App\Enums\FollowUpType;
use App\Enums\RoleSlug;
use App\Http\Requests\StoreAssignmentRequest;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\AssignmentMember;
use App\Models\Folder;
use App\Models\FollowUp;
use App\Models\RequestBatch;
use App\Models\Unit;
use App\Models\User;
use App\Services\FolderFileList;
use App\Services\RequestBatchRows;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H-04 Penugasan dan H-05 Ruang Penugasan (US-05 sampai US-08) dengan empat tab: Dokumen, Permintaan, Tim, dan Tindak Lanjut
 * (US-54).
 */
class AssignmentController extends Controller
{
    public const string DocumentTab = 'dokumen';

    public const string RequestTab = 'permintaan';

    public const string TeamTab = 'tim';

    public const string FollowUpTab = 'tindak-lanjut';

    private const array Tabs = [self::DocumentTab, self::RequestTab, self::TeamTab, self::FollowUpTab];

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Assignment::class);

        $user = $request->user();
        $isArchiveTab = $request->query('tab') === 'arsip';

        $assignments = Assignment::query()
            ->with(['unit', 'teamLead'])
            ->where('status', $isArchiveTab ? AssignmentStatus::Ditutup : AssignmentStatus::Aktif)
            // Sama dengan AssignmentPolicy::view: auditor hanya melihat penugasan tempat ia ditunjuk.
            ->unless($user->seesAllAssignments(), fn (Builder $query) => $query->whereMember($user))
            ->orderByDesc('year')
            ->orderByDesc('sequence_number')
            ->get();

        return Inertia::render('Penugasan/Index', [
            'tab' => $isArchiveTab ? 'arsip' : 'aktif',
            'assignments' => $assignments->map(fn (Assignment $assignment): array => [
                'id' => $assignment->id,
                'code' => $assignment->code,
                'title' => $assignment->title,
                'year' => $assignment->year,
                'unit' => $assignment->unit->name,
                'team_lead' => $assignment->teamLead?->name,
                'start_date' => $assignment->start_date->toDateString(),
                'closed_at' => $assignment->closed_at?->toDateString(),
                'reopen_request_pending' => $assignment->isClosed() && ApprovalRequest::isPendingFor(ApprovalType::BukaKunciPenugasan, $assignment),
            ]),
            'can' => ['create' => $user->can('create', Assignment::class)],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Assignment::class);

        return Inertia::render('Penugasan/Buat', [
            'units' => Unit::query()->orderBy('id')->get(['id', 'code', 'name']),
            'auditors' => $this->activeAuditors()->map->only(['id', 'name', 'email']),
            'today' => now()->toDateString(),
        ]);
    }

    public function store(StoreAssignmentRequest $request, CreateAssignment $createAssignment): RedirectResponse
    {
        $assignment = $createAssignment->handle($request->user(), $request->validated());

        Inertia::flash('success', "Penugasan {$assignment->code} dibuat.");

        return redirect()->route('penugasan.show', $assignment);
    }

    public function show(Request $request, Assignment $assignment, FolderFileList $folderFileList, RequestBatchRows $requestRows): Response
    {
        $user = $request->user();
        // Penerima share folder hanya melihat folder yang dibagikan, tanpa daftar auditor dan permintaan (US-19).
        $canViewDetails = $user->can('view', $assignment);
        abort_unless($canViewDetails || $user->can('viewShared', $assignment), 403);

        $assignment->load(['unit', 'teamLead', 'members.user']);
        $visibleFolders = $this->visibleFolders($assignment, $user);
        $canManageMembers = $user->can('manageMembers', $assignment);
        $activeFolders = $visibleFolders->reject->isArchived()->values();

        // Penerima share hanya melihat folder yang dibagikan, tanpa tab lain.
        $tab = $canViewDetails && in_array($request->query('tab'), self::Tabs, true) ? $request->query('tab') : self::DocumentTab;

        // Folder yang dibuka (US-09); tanpa pilihan, atau bila foldernya tidak boleh dilihat, daftar folder teratas.
        $selectedFolder = $tab === self::DocumentTab ? $activeFolders->firstWhere('id', $request->integer('folder')) : null;
        $requestsFolder = $canViewDetails ? $activeFolders->first(fn (Folder $folder): bool => $folder->template?->purpose === FolderPurpose::PermintaanDokumen) : null;
        $showsRequests = $tab === self::RequestTab || ($selectedFolder !== null && $selectedFolder->is($requestsFolder));

        return Inertia::render('Penugasan/Show', [
            'tab' => $tab,
            'assignment' => [
                'id' => $assignment->id,
                'code' => $assignment->code,
                'title' => $assignment->title,
                'year' => $assignment->year,
                'unit' => $assignment->unit->name,
                'status' => $assignment->status->value,
                'status_label' => $assignment->status->label(),
                'start_date' => $assignment->start_date->toDateString(),
                'end_date' => $assignment->end_date?->toDateString(),
                'closed_at' => $assignment->closed_at?->toDateString(),
                'reopen_request_pending' => $assignment->isClosed() && ApprovalRequest::isPendingFor(ApprovalType::BukaKunciPenugasan, $assignment),
                'team_lead' => $assignment->teamLead?->name,
            ],
            'requestsFolderId' => $requestsFolder?->id,
            // Permintaan terkait, dari data yang sama dengan menu Permintaan Dokumen (US-50).
            'requests' => $showsRequests ? $requestRows->forAssignment($assignment, $user) : [],
            'requestCount' => $canViewDetails ? RequestBatch::query()->where('assignment_id', $assignment->id)->visibleTo($user)->count() : 0,
            'folders' => $activeFolders->map(fn (Folder $folder): array => $this->folderData($folder, $user)),
            'selectedFolder' => $selectedFolder === null ? null : $folderFileList->forFolder($selectedFolder, $user),
            'uploadRules' => $folderFileList->uploadRules(),
            'archivedFolders' => $visibleFolders->filter->isArchived()
                ->map(fn (Folder $folder): array => [
                    'id' => $folder->id,
                    'name' => $folder->name,
                    'archived_at' => $folder->archived_at->toDateString(),
                ])
                ->values(),
            'members' => ! $canViewDetails ? [] : $assignment->members
                ->sortBy(fn (AssignmentMember $member): string => $member->user->name)
                ->map(fn (AssignmentMember $member): array => [
                    'id' => $member->id,
                    'name' => $member->user->name,
                    'email' => $member->user->email,
                    'can_access_confidential' => $member->can_access_confidential,
                    'is_team_lead' => $member->user_id === $assignment->team_lead_id,
                ])
                ->values(),
            'availableAuditors' => $canManageMembers
                ? $this->activeAuditors()
                    ->whereNotIn('id', $assignment->members->pluck('user_id'))
                    ->map->only(['id', 'name', 'email'])
                    ->values()
                : [],
            'followUps' => ! $canViewDetails ? [] : $this->followUps($assignment),
            'followUpTypes' => collect(FollowUpType::cases())->map(fn (FollowUpType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'delivered_label' => $type->deliveredLabel(),
                'term_label' => $type->termLabel(),
            ]),
            'can' => [
                'close' => $user->can('close', $assignment),
                'manageFollowUps' => $user->can('manageFollowUps', $assignment),
                'reopen' => $user->can('reopen', $assignment),
                'manageMembers' => $canManageMembers,
                'viewDetails' => $canViewDetails,
                'createRequest' => $canViewDetails && $user->can('create', RequestBatch::class) && RequestBatch::linkableAssignments($user)->contains($assignment),
            ],
        ]);
    }

    /**
     * Tindak lanjut bertenggat Piagam (F-21): yang belum selesai lebih dulu, urut tenggat.
     *
     * @return list<array<string, mixed>>
     */
    private function followUps(Assignment $assignment): array
    {
        $today = CarbonImmutable::now(config('app.business_timezone'))->toDateString();

        return $assignment->followUps()
            ->with('escalation')
            ->orderByRaw('completed_on is not null')
            ->orderBy('due_on')
            ->get()
            ->map(fn (FollowUp $followUp): array => [
                'id' => $followUp->id,
                'type' => $followUp->type->value,
                'label' => $followUp->label(),
                'title' => $followUp->title,
                'delivered_label' => $followUp->type->deliveredLabel(),
                'delivered_on' => $followUp->delivered_on->toDateString(),
                'due_on' => $followUp->due_on->toDateString(),
                'term_label' => $followUp->type->termLabel(),
                'completed_on' => $followUp->completed_on?->toDateString(),
                'is_overdue' => ! $followUp->isCompleted() && $followUp->due_on->toDateString() < $today,
                'is_escalated' => $followUp->escalation?->status === EscalationStatus::Diteruskan,
            ])
            ->all();
    }

    /**
     * Load every folder of the assignment once and wire up parents in memory, so the
     * policy can walk ancestors for the Rahasia check without extra queries.
     *
     * @return Collection<int, Folder>
     */
    private function visibleFolders(Assignment $assignment, User $user): Collection
    {
        $canViewDetails = $user->can('view', $assignment);
        $seesConfidential = $user->can('accessConfidential', $assignment);
        $folders = $assignment->folders()
            ->with('template')
            ->withCount([
                // Jumlah berkas Rahasia tidak diungkap kepada yang tidak bisa membukanya.
                'files' => fn (Builder $files) => $files->unless($seesConfidential, fn (Builder $visible) => $visible->where('classification', '!=', Classification::Rahasia)),
                'fileLinks' => fn (Builder $links) => $links->unless($canViewDetails, fn (Builder $hidden) => $hidden->whereRaw('1 = 0')),
            ])
            ->orderBy('name')
            ->get();
        $foldersById = $folders->keyBy('id');

        foreach ($folders as $folder) {
            $folder->setRelation('assignment', $assignment);
            $folder->setRelation('parent', $foldersById->get($folder->parent_id));
        }

        return $folders->filter(fn (Folder $folder): bool => $user->can('view', $folder))->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function folderData(Folder $folder, User $user): array
    {
        $allowedLabels = fn (callable $isAllowed): array => collect(Classification::cases())
            ->filter($isAllowed)
            ->map(fn (Classification $classification): string => $classification->value)
            ->values()
            ->all();

        return [
            'id' => $folder->id,
            'parent_id' => $folder->parent_id,
            'name' => $folder->name,
            // Kegunaan folder baku, dari templatnya; dipakai di daftar folder dan saat foldernya kosong.
            'description' => $folder->template?->description,
            'file_count' => $folder->files_count,
            'link_count' => $folder->file_links_count,
            'classification' => $folder->classification->value,
            'classification_label' => $folder->classification->label(),
            'is_protected' => $folder->isProtected(),
            'is_locked' => $folder->is_locked,
            'can' => [
                'createSubfolder' => $user->can('createSubfolder', $folder),
                'rename' => $user->can('rename', $folder),
                'move' => $user->can('move', $folder),
                'archive' => $user->can('archive', $folder),
                'changeLabel' => $user->can('changeLabel', $folder),
            ],
            'allowed_labels' => $allowedLabels(fn (Classification $label): bool => $user->can('changeLabel', [$folder, $label])),
            'allowed_child_labels' => $allowedLabels(fn (Classification $label): bool => $user->can('applyLabelUnder', [$folder, $label])),
        ];
    }

    /**
     * @return Collection<int, User>
     */
    private function activeAuditors(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereRelation('roles', 'slug', RoleSlug::AuditorSpi)
            ->orderBy('name')
            ->get();
    }
}
