<?php

namespace App\Http\Controllers;

use App\Actions\CreateRequestBatch;
use App\Enums\DocumentRequestStatus;
use App\Http\Requests\StoreRequestBatchRequest;
use App\Http\Requests\UpdateRequestBatchDueDateRequest;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\Holiday;
use App\Models\RequestBatch;
use App\Models\User;
use App\Services\RequestFormOptions;
use App\Services\RequestProgress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H-15 daftar permintaan dokumen, H-16 buat permintaan, dan H-17 kartu per unit (US-38, US-39).
 */
class RequestBatchController extends Controller
{
    public function __construct(private RequestProgress $progress) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', RequestBatch::class);

        $user = $request->user();
        $isArchiveTab = $request->query('tab') === 'arsip';
        $isUnitView = $this->isUnitView($user);
        $isTeam = $this->isTeam($user);
        $assignment = $isUnitView ? null : $this->filteredAssignment($request, $user);

        $batches = RequestBatch::query()
            ->visibleTo($user)
            ->where('status', $isArchiveTab ? DocumentRequestStatus::Selesai : DocumentRequestStatus::Terbuka)
            ->when($assignment, fn (Builder $query) => $query->where('assignment_id', $assignment->id))
            ->with([
                'assignment',
                'documentRequests' => fn ($rooms) => $rooms
                    ->unless($isTeam, fn (Builder $visible) => $visible->visibleTo($user))
                    ->with($this->progress->itemsFor($user)),
            ])
            ->orderBy('due_date', $isArchiveTab ? 'desc' : 'asc')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('PermintaanDokumen/Index', [
            'tab' => $isArchiveTab ? 'arsip' : 'aktif',
            'isUnitView' => $isUnitView,
            // PIC tanpa bidang saat bidang sudah diatur Kepala SPI (PRD r3 A-7).
            'needsDivision' => $isUnitView && ! $user->representsWholeUnit() && $user->divisions->isEmpty(),
            'assignment' => $assignment?->only(['id', 'code']),
            'batches' => $batches->map(fn (RequestBatch $batch): array => $this->rowData($batch, $user, $isUnitView)),
            'can' => ['create' => $user->can('create', RequestBatch::class)],
        ]);
    }

    public function create(Request $request, RequestFormOptions $options): Response
    {
        Gate::authorize('create', RequestBatch::class);

        $assignments = RequestBatch::linkableAssignments($request->user());

        return Inertia::render('PermintaanDokumen/Buat', [
            ...$options->all(),
            'assignments' => $assignments->map->only(['id', 'code', 'title']),
            'defaultAssignmentId' => $assignments->firstWhere('id', $request->integer('penugasan'))?->id,
            'defaultUnitId' => $assignments->firstWhere('id', $request->integer('penugasan'))?->unit_id,
            'today' => now(config('app.business_timezone'))->toDateString(),
            'holidays' => Holiday::upcomingDescriptions(),
        ]);
    }

    public function store(StoreRequestBatchRequest $request, CreateRequestBatch $createRequestBatch): RedirectResponse
    {
        $batch = $createRequestBatch->handle($request->user(), $request->details(), $request->units());

        Inertia::flash('success', "Permintaan \"{$batch->name}\" dibuat untuk ".count($request->units()).' unit.');

        return redirect()->route('permintaan-dokumen.show', $batch);
    }

    public function show(Request $request, RequestBatch $batch): Response|RedirectResponse
    {
        Gate::authorize('view', $batch);

        $user = $request->user();

        // PIC langsung masuk ke ruang unitnya.
        if ($this->isUnitView($user)) {
            return redirect()->route('permintaan-dokumen.ruang.show', [$batch, $batch->documentRequests()->visibleTo($user)->sole()]);
        }

        $batch->load(['assignment', 'creator', 'documentRequests' => fn ($rooms) => $rooms
            ->unless($this->isTeam($user), fn (Builder $visible) => $visible->visibleTo($user))
            ->orderBy('unit_id')
            ->with(['unit', 'divisions', 'folder', ...$this->progress->itemsFor($user)])]);
        $batch->documentRequests->each->setRelation('batch', $batch);
        $canConduct = $user->can('conduct', $batch);

        return Inertia::render('PermintaanDokumen/Show', [
            'batch' => [
                'id' => $batch->id,
                'name' => $batch->name,
                'description' => $batch->description,
                'due_date' => $batch->due_date->toDateString(),
                'is_past_due' => $batch->isPastDue(),
                'status' => $batch->status->value,
                'status_label' => $batch->status->label(),
                'creator' => $batch->creator->name,
                'created_at' => $batch->created_at->toIso8601String(),
                'is_read_only' => $batch->isReadOnly(),
                'assignment' => $batch->assignment === null ? null : [
                    'code' => $batch->assignment->code,
                    'url' => $user->can('view', $batch->assignment) ? route('penugasan.show', $batch->assignment) : null,
                ],
            ],
            'rooms' => $batch->documentRequests->map(fn (DocumentRequest $documentRequest): array => $this->progress->card($documentRequest, $user)),
            'maxReasonLength' => UpdateRequestBatchDueDateRequest::MaxReasonLength,
            'today' => now(config('app.business_timezone'))->toDateString(),
            'holidays' => $canConduct ? Holiday::upcomingDescriptions() : [],
            'can' => ['conduct' => $canConduct],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rowData(RequestBatch $batch, User $user, bool $isUnitView): array
    {
        $rooms = $batch->documentRequests->each->setRelation('batch', $batch);
        $status = ($isUnitView ? $rooms->first() : $batch)->status;

        return [
            'id' => $batch->id,
            'name' => $batch->nameFor($user),
            'due_date' => $batch->due_date->toDateString(),
            'is_past_due' => $batch->isPastDue(),
            'status' => $status->value,
            'status_label' => $status->label(),
            'assignment_code' => $isUnitView ? null : $batch->assignment?->code,
            'unit_count' => $rooms->count(),
            'completed_unit_count' => $this->progress->completedCount($rooms),
            'progress' => $this->progress->of($rooms),
            'url' => route('permintaan-dokumen.show', $batch),
        ];
    }

    private function filteredAssignment(Request $request, User $user): ?Assignment
    {
        $assignment = Assignment::query()->find($request->integer('penugasan'));

        return $assignment !== null && $user->can('view', $assignment) ? $assignment : null;
    }

    /**
     * Tim SPI dan Dewan Pengawas melihat kartu semua unit, termasuk jumlah di ruang Rahasia yang tidak bisa mereka buka.
     */
    private function isTeam(User $user): bool
    {
        return $user->isSpiTeamMember() || $user->seesAllAssignments();
    }

    private function isUnitView(User $user): bool
    {
        return $user->isUnitPic();
    }
}
