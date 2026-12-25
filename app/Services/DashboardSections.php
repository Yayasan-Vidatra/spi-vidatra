<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\DocumentRequestStatus;
use App\Enums\EscalationStatus;
use App\Enums\EscalationType;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use App\Enums\ShareStatus;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\DocumentRequest;
use App\Models\Escalation;
use App\Models\File;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\FollowUp;
use App\Models\RequestBatch;
use App\Models\RequestItem;
use App\Models\Share;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Bagian-bagian H-03 Dasbor per peran (US-28). Setiap bagian memakai aturan akses yang sudah ada: auditor hanya
 * penugasan tempat ia ditunjuk (AssignmentPolicy::view), berkas lewat File::visibleTo, PIC hanya unitnya sendiri, dan
 * yang dibagikan lewat ShareAccess seperti H-10.
 */
class DashboardSections
{
    public const int NotificationLimit = 20;

    public const int ListLimit = 50;

    public const int LatestFileLimit = 10;

    public const int ActiveRequestLimit = 5;

    /**
     * Tindak lanjut "mendekati tenggat" di dasbor Kepala SPI (keputusan Langkah 5b).
     */
    public const int FollowUpWarningWorkingDays = 5;

    public function __construct(
        private NotificationLinks $notificationLinks,
        private ShareAccess $shareAccess,
        private WorkingCalendar $calendar,
        private RequestProgress $requestProgress,
        private RequestBatchRows $requestRows,
    ) {}

    /**
     * Latest notifications. A notification with a page the user may open links through the open route, which
     * marks it read before going there. `other_role` names the role to switch to when only that role may open the page (US-56).
     *
     * @return list<array{id: string, message: string, created_at: string, is_read: bool, url: string|null, other_role: string|null}>
     */
    public function notifications(User $user): array
    {
        $notifications = $user->notifications()->latest()->limit(self::NotificationLimit)->get();
        $targets = $this->notificationLinks->targets($user, $notifications);
        $otherRoles = $this->notificationLinks->otherRoles($user, $notifications->reject(fn (DatabaseNotification $notification): bool => isset($targets[$notification->id])));

        return $notifications->map(fn (DatabaseNotification $notification): array => [
            'id' => $notification->id,
            'message' => $notification->data['message'] ?? '',
            'created_at' => $notification->created_at->toIso8601String(),
            'is_read' => $notification->read_at !== null,
            'url' => isset($targets[$notification->id]) ? route('notifikasi.buka', $notification->id) : null,
            'other_role' => $otherRoles[$notification->id] ?? null,
        ])->values()->all();
    }

    /**
     * Pengajuan dan berbagi Rahasia yang menunggu keputusan di H-09 (Dewan Pengawas).
     *
     * @return array{requests: int, shares: int, url: string}
     */
    public function pendingApprovals(): array
    {
        return [
            'requests' => ApprovalRequest::query()->awaitingDecision()->count(),
            'shares' => Share::query()->where('status', ShareStatus::Menunggu)->whereDate('expires_on', '>=', Share::today())->count(),
            'url' => route('persetujuan.index'),
        ];
    }

    /**
     * Penugasan aktif dikelompokkan per unit (Dewan Pengawas). Judul tidak dikirim: kode sudah memuatnya.
     *
     * @return list<array{unit: string, assignments: list<array{id: int, code: string, url: string}>}>
     */
    public function activeAssignmentsByUnit(): array
    {
        return Assignment::query()
            ->where('status', AssignmentStatus::Aktif)
            ->with('unit')
            ->orderBy('unit_id')
            ->orderByDesc('year')
            ->orderByDesc('sequence_number')
            ->get()
            ->groupBy('unit_id')
            ->map(fn ($assignments): array => [
                'unit' => $assignments->first()->unit->name,
                'assignments' => $assignments->map(fn (Assignment $assignment): array => [
                    'id' => $assignment->id,
                    'code' => $assignment->code,
                    'url' => route('penugasan.show', $assignment),
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Penugasan aktif yang boleh dilihat pengguna, dengan jumlah slot terlambat dan slot yang menunggu diperiksa.
     *
     * @return list<array{id: int, code: string, unit: string, overdue_count: int, awaiting_review_count: int, url: string}>
     */
    public function activeAssignments(User $user, CarbonImmutable $today): array
    {
        return Assignment::query()
            ->where('status', AssignmentStatus::Aktif)
            ->unless($user->seesAllAssignments(), fn (Builder $query) => $query->whereMember($user))
            ->with('unit')
            ->with(['requestBatches' => fn ($batches) => $batches->withCount([
                'items as overdue_count' => fn (Builder $items) => $this->whereOverdue($items, $today),
                'items as awaiting_review_count' => fn (Builder $items) => $this->whereAwaitingReview($items),
            ])])
            ->orderByDesc('year')
            ->orderByDesc('sequence_number')
            ->get()
            ->map(fn (Assignment $assignment): array => [
                'id' => $assignment->id,
                'code' => $assignment->code,
                'unit' => $assignment->unit->name,
                'overdue_count' => (int) $assignment->requestBatches->sum('overdue_count'),
                'awaiting_review_count' => (int) $assignment->requestBatches->sum('awaiting_review_count'),
                'url' => route('penugasan.show', $assignment),
            ])
            ->all();
    }

    /**
     * Dokumen Terlambat (KF-08) di permintaan yang boleh dilihat pengguna, tenggat terlama dulu.
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function overdueItems(User $user, CarbonImmutable $today): array
    {
        return $this->itemList($this->whereOverdue($this->visibleItems($user), $today), fn (RequestItem $item): array => [
            'days_late' => (int) CarbonImmutable::parse($item->dueDate()->toDateString(), config('app.business_timezone'))->diffInDays($today),
        ]);
    }

    /**
     * Slot yang sudah diunggah PIC dan menunggu diperiksa auditor, tenggat terlama dulu.
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function itemsAwaitingReview(User $user): array
    {
        return $this->itemList($this->whereAwaitingReview($this->visibleItems($user)), fn (RequestItem $item): array => [
            'submitted_at' => $item->submitted_at?->toIso8601String(),
        ]);
    }

    /**
     * Permintaan dokumen yang masih terbuka dengan kemajuannya, tenggat terdekat dulu; baris dan aksesnya sama dengan H-15.
     *
     * @return list<array<string, mixed>>
     */
    public function activeRequests(User $user): array
    {
        return $this->requestRows->of(
            RequestBatch::query()->where('status', DocumentRequestStatus::Terbuka)->orderBy('due_date')->orderByDesc('id')->limit(self::ActiveRequestLimit),
            $user,
        )->values()->all();
    }

    /**
     * Dokumen unit di folder penugasan aktif yang sudah punya versi Diterima yang lebih baru (US-52). Yang versi barunya sudah
     * ada di folder yang sama tidak ikut, seperti di H-05.
     *
     * @return array{total: int, items: list<array{id: int, name: string, unit: string, folder: string, version_number: int, newer_version_number: int, url: string}>}
     */
    public function outdatedLinks(User $user): array
    {
        $links = FileLink::query()
            ->whereHas('folder.assignment', fn (Builder $assignments) => $assignments
                ->where('status', AssignmentStatus::Aktif)
                ->unless($user->seesAllAssignments(), fn (Builder $own) => $own->whereMember($user)))
            ->whereHas('file.requestItem', fn (Builder $items) => $items
                ->where('status', RequestItemStatus::Diterima)
                ->whereColumn('request_items.accepted_version_id', '!=', 'file_links.file_version_id'))
            ->with([
                'version',
                'folder.assignment.members',
                'folder.fileLinks',
                'file.folder.parent.parent',
                'file.folder.documentRequest' => fn ($rooms) => $rooms->with(['unit', 'folder', 'batch.assignment.members']),
                'file.requestItem.acceptedVersion',
            ])
            ->orderBy('id')
            ->get()
            ->reject(fn (FileLink $link): bool => $link->folder->fileLinks->contains('file_version_id', $link->file->requestItem->accepted_version_id))
            ->filter(fn (FileLink $link): bool => $user->can('update', $link));

        return [
            'total' => $links->count(),
            'items' => $links->take(self::ListLimit)->map(fn (FileLink $link): array => [
                'id' => $link->id,
                'name' => $link->file->requestItem->name,
                'unit' => $link->file->folder->documentRequest->unit->name,
                'folder' => $link->folder->name,
                'version_number' => $link->version->version_number,
                'newer_version_number' => $link->file->requestItem->acceptedVersion->version_number,
                'url' => route('penugasan.show', ['assignment' => $link->folder->assignment_id, 'folder' => $link->folder_id]),
            ])->values()->all(),
        ];
    }

    /**
     * Jumlah dokumen yang menunggu diperiksa, untuk penanda di menu.
     */
    public function awaitingReviewCount(User $user): int
    {
        return $this->whereAwaitingReview($this->visibleItems($user))->count();
    }

    /**
     * Tindak lanjut yang belum selesai: yang sudah lewat tenggat, dan yang tenggatnya dalam 5 hari kerja (Kepala SPI).
     *
     * @return array{overdue: list<array<string, mixed>>, due_soon: list<array<string, mixed>>}
     */
    public function followUps(CarbonImmutable $today): array
    {
        $followUps = FollowUp::query()
            ->whereNull('completed_on')
            ->whereDate('due_on', '<=', $this->calendar->addWorkingDays($today, self::FollowUpWarningWorkingDays)->toDateString())
            ->with('assignment.unit')
            ->orderBy('due_on')
            ->limit(self::ListLimit)
            ->get()
            ->map(fn (FollowUp $followUp): array => [
                'id' => $followUp->id,
                'name' => $followUp->label(),
                'assignment_code' => $followUp->assignment->code,
                'unit' => $followUp->assignment->unit->name,
                'due_on' => $followUp->due_on->toDateString(),
                'is_overdue' => $followUp->due_on->toDateString() < $today->toDateString(),
                'url' => route('penugasan.show', $followUp->assignment_id),
            ]);

        return [
            'overdue' => $followUps->where('is_overdue', true)->values()->all(),
            'due_soon' => $followUps->where('is_overdue', false)->values()->all(),
        ];
    }

    /**
     * Escalations still Diteruskan (UC-17 langkah 3), oldest first.
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function escalations(): array
    {
        $query = Escalation::query()->where('status', EscalationStatus::Diteruskan);

        $escalations = (clone $query)
            ->with(['subject' => fn (MorphTo $subject) => $subject->morphWith([
                RequestItem::class => ['documentRequest.batch.assignment', 'documentRequest.unit'],
                DocumentRequest::class => ['batch.assignment', 'unit'],
                FollowUp::class => ['assignment.unit'],
            ])])
            ->orderBy('escalated_at')
            ->orderBy('id')
            ->limit(self::ListLimit)
            ->get();

        return [
            'total' => $query->count(),
            'items' => $escalations->map(fn (Escalation $escalation): array => $escalation->type === EscalationType::TindakLanjut
                ? $this->followUpEscalation($escalation)
                : $this->requestEscalation($escalation))->values()->all(),
        ];
    }

    /**
     * Berkas yang terakhir diunggah atau diperbarui di antara berkas yang boleh dilihat pengguna (File::visibleTo), sehingga
     * berkas Rahasia hanya tampil bagi yang berhak.
     *
     * @return list<array{id: int, name: string, classification: string, classification_label: string, folder: string, assignment_code: string|null, updated_at: string, url: string}>
     */
    public function latestFiles(User $user): array
    {
        return File::query()
            ->visibleTo($user)
            ->whereNotNull('current_version_id')
            ->with(['folder.assignment', 'folder.documentRequest.batch.assignment'])
            ->latest('updated_at')
            ->latest('id')
            ->limit(self::LatestFileLimit)
            ->get()
            ->map(fn (File $file): array => [
                'id' => $file->id,
                'name' => $file->original_name,
                'classification' => $file->classification->value,
                'classification_label' => $file->classification->label(),
                'folder' => $file->folder->name,
                'assignment_code' => $file->folder->relatedAssignment()?->code,
                'updated_at' => $file->updated_at->toIso8601String(),
                'url' => route('berkas.show', $file),
            ])
            ->all();
    }

    /**
     * Permintaan dokumen terbuka untuk PIC di unit dan bidangnya, tenggat terdekat dulu, tanpa kode penugasan seperti H-15.
     *
     * @return list<array{id: int, name: string, due_date: string, is_past_due: bool, item_count: int, pending_count: int, overdue_count: int, url: string}>
     */
    public function unitRequests(User $user): array
    {
        if ($user->unit_id === null) {
            return [];
        }

        return DocumentRequest::query()
            ->visibleTo($user)
            ->where('status', DocumentRequestStatus::Terbuka)
            ->with(['batch', ...$this->requestProgress->itemsFor($user)])
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(function (DocumentRequest $documentRequest): array {
                $progress = $this->requestProgress->of(collect([$documentRequest]));

                return [
                    'id' => $documentRequest->id,
                    'name' => $documentRequest->batch->unitFacingName(),
                    'due_date' => $documentRequest->due_date->toDateString(),
                    'is_past_due' => $documentRequest->isPastDue(),
                    'item_count' => $progress['requested'],
                    'pending_count' => $progress['not_uploaded'] + $progress['needs_fix'],
                    'overdue_count' => $progress['overdue'],
                    'url' => route('permintaan-dokumen.ruang.show', [$documentRequest->request_batch_id, $documentRequest]),
                ];
            })
            ->all();
    }

    /**
     * Yang dibagikan kepada pengguna dan masih berlaku, kedaluwarsa terdekat dulu; isinya dibuka di H-10.
     *
     * @return list<array{id: int, type: string, name: string, classification: string, classification_label: string, assignment_code: string|null, expires_on: string, shared_by: string}>
     */
    public function sharesReceived(User $user): array
    {
        return $this->shareAccess->sharesFor($user)
            ->load('sharer')
            ->sortBy('expires_on')
            ->map(fn (Share $share): array => [
                'id' => $share->id,
                'type' => $share->shareable instanceof Folder ? 'folder' : 'berkas',
                'name' => $share->shareable instanceof Folder ? $share->shareable->name : $share->shareable->original_name,
                'classification' => $share->shareable->classification->value,
                'classification_label' => $share->shareable->classification->label(),
                // Seperti H-08 dan H-10, kode penugasan tidak ditampilkan ke unit.
                'assignment_code' => $user->hasRole(RoleSlug::PicUnit) ? null : $share->assignment()?->code,
                'expires_on' => $share->expires_on->toDateString(),
                'shared_by' => $share->sharer->name,
            ])
            ->values()
            ->all();
    }

    /**
     * Dokumen permintaan terbuka yang boleh dilihat pengguna, kecuali yang penugasan terkaitnya sudah ditutup.
     *
     * @return Builder<RequestItem>
     */
    private function visibleItems(User $user): Builder
    {
        return RequestItem::query()->whereHas('documentRequest', fn (Builder $requests) => $requests
            ->where('status', DocumentRequestStatus::Terbuka)
            ->visibleTo($user)
            ->inOpenAssignment());
    }

    /**
     * Terlambat (KF-08): unit masih berutang unggahan dan tenggat dokumennya di permintaan terbuka sudah lewat. Counterpart:
     * RequestItem::isOverdue().
     *
     * @param  Builder<RequestItem>  $items
     * @return Builder<RequestItem>
     */
    private function whereOverdue(Builder $items, CarbonImmutable $today): Builder
    {
        return $items
            ->withDeadline()
            ->whereIn('request_items.status', [RequestItemStatus::Menunggu, RequestItemStatus::PerluPerbaikan])
            ->dueBefore($today->toDateString())
            ->whereHas('documentRequest', fn (Builder $requests) => $requests->where('status', DocumentRequestStatus::Terbuka));
    }

    /**
     * @param  Builder<RequestItem>  $items
     * @return Builder<RequestItem>
     */
    private function whereAwaitingReview(Builder $items): Builder
    {
        return $items->current()->where('request_items.status', RequestItemStatus::Diunggah);
    }

    /**
     * @param  Builder<RequestItem>  $query
     * @param  callable(RequestItem): array<string, mixed>  $extra
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    private function itemList(Builder $query, callable $extra): array
    {
        $items = (clone $query)
            ->with(['documentRequest.batch.assignment', 'documentRequest.unit'])
            ->join('document_requests', 'document_requests.id', '=', 'request_items.document_request_id')
            ->orderByRaw('coalesce(request_items.correction_due_date, document_requests.due_date)')
            ->orderBy('request_items.document_request_id')
            ->orderBy('request_items.sort_order')
            ->select('request_items.*')
            ->limit(self::ListLimit)
            ->get();

        return [
            'total' => $query->count(),
            'items' => $items->map(fn (RequestItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'status_label' => $item->status->label(),
                'assignment_code' => $item->documentRequest->batch->assignment?->code,
                'request' => $item->documentRequest->batch->name,
                'unit' => $item->documentRequest->unit->name,
                'due_date' => $item->dueDate()->toDateString(),
                'url' => route('permintaan-dokumen.ruang.show', [$item->documentRequest->request_batch_id, $item->document_request_id]),
                ...$extra($item),
            ])->values()->all(),
        ];
    }

    /**
     * Dokumen yang belum Diterima, atau unit tanpa dokumen tertunggak yang belum ditandai selesai (US-47).
     *
     * @return array<string, mixed>
     */
    private function requestEscalation(Escalation $escalation): array
    {
        /** @var RequestItem|DocumentRequest $subject */
        $subject = $escalation->subject;
        $item = $subject instanceof RequestItem ? $subject : null;
        $documentRequest = $item === null ? $subject : $item->documentRequest;

        return [
            'id' => $escalation->id,
            'type_label' => $escalation->type->label(),
            'name' => $item->name ?? 'Unit belum ditandai selesai',
            'status_label' => $subject->status->label(),
            'hold_label' => $item === null ? $documentRequest->holdLabel() : $item->status->holdLabel(),
            'assignment_code' => $documentRequest->batch->assignment?->code,
            'request' => $documentRequest->batch->name,
            'unit' => $documentRequest->unit->name,
            'due_date' => ($item === null ? $documentRequest->lastDueDate() : $item->dueDate())->toDateString(),
            'charter_deadline' => $escalation->charter_deadline->toDateString(),
            'escalated_at' => $escalation->escalated_at->toIso8601String(),
            'url' => route('permintaan-dokumen.ruang.show', [$documentRequest->request_batch_id, $documentRequest]),
        ];
    }

    /**
     * Tindak lanjut yang melewati tenggat Piagam (F-21), dengan kolom yang sama seperti slot permintaan.
     *
     * @return array<string, mixed>
     */
    private function followUpEscalation(Escalation $escalation): array
    {
        /** @var FollowUp $followUp */
        $followUp = $escalation->subject;

        return [
            'id' => $escalation->id,
            'type_label' => $escalation->type->label(),
            'name' => $followUp->label(),
            'status_label' => 'Belum selesai',
            'hold_label' => "{$followUp->type->deliveredLabel()} {$followUp->delivered_on->toDateString()}",
            'assignment_code' => $followUp->assignment->code,
            'request' => null,
            'unit' => $followUp->assignment->unit->name,
            'due_date' => $followUp->due_on->toDateString(),
            'charter_deadline' => $escalation->charter_deadline->toDateString(),
            'escalated_at' => $escalation->escalated_at->toIso8601String(),
            'url' => route('penugasan.show', $followUp->assignment_id),
        ];
    }
}
