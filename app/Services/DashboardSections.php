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
use App\Models\Folder;
use App\Models\FollowUp;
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

    /**
     * Tindak lanjut "mendekati tenggat" di dasbor Kepala SPI (keputusan Langkah 5b).
     */
    public const int FollowUpWarningWorkingDays = 5;

    public function __construct(
        private NotificationLinks $notificationLinks,
        private ShareAccess $shareAccess,
        private WorkingCalendar $calendar,
    ) {}

    /**
     * Latest notifications. A notification with a page the user may open links through the open route, which
     * marks it read before going there.
     *
     * @return list<array{id: string, message: string, created_at: string, is_read: bool, url: string|null}>
     */
    public function notifications(User $user): array
    {
        $notifications = $user->notifications()->latest()->limit(self::NotificationLimit)->get();
        $targets = $this->notificationLinks->targets($user, $notifications);

        return $notifications->map(fn (DatabaseNotification $notification): array => [
            'id' => $notification->id,
            'message' => $notification->data['message'] ?? '',
            'created_at' => $notification->created_at->toIso8601String(),
            'is_read' => $notification->read_at !== null,
            'url' => isset($targets[$notification->id]) ? route('notifikasi.buka', $notification->id) : null,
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
     * Penugasan aktif dikelompokkan per unit (Dewan Pengawas).
     *
     * @return list<array{unit: string, assignments: list<array{id: int, code: string, title: string, url: string}>}>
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
                    'title' => $assignment->title,
                    'url' => route('penugasan.show', $assignment),
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Penugasan aktif yang boleh dilihat pengguna, dengan jumlah slot terlambat dan slot yang menunggu diperiksa.
     *
     * @return list<array{id: int, code: string, title: string, unit: string, overdue_count: int, awaiting_review_count: int, url: string}>
     */
    public function activeAssignments(User $user, CarbonImmutable $today): array
    {
        return Assignment::query()
            ->where('status', AssignmentStatus::Aktif)
            ->unless($user->seesAllAssignments(), fn (Builder $query) => $query->whereMember($user))
            ->with('unit')
            ->withCount([
                'requestItems as overdue_count' => fn (Builder $items) => $this->whereOverdue($items, $today),
                'requestItems as awaiting_review_count' => fn (Builder $items) => $this->whereAwaitingReview($items),
            ])
            ->orderByDesc('year')
            ->orderByDesc('sequence_number')
            ->get()
            ->map(fn (Assignment $assignment): array => [
                'id' => $assignment->id,
                'code' => $assignment->code,
                'title' => $assignment->title,
                'unit' => $assignment->unit->name,
                'overdue_count' => (int) $assignment->overdue_count,
                'awaiting_review_count' => (int) $assignment->awaiting_review_count,
                'url' => route('penugasan.show', $assignment),
            ])
            ->all();
    }

    /**
     * Slot Terlambat (KF-08) di penugasan aktif yang boleh dilihat pengguna, tenggat terlama dulu.
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function overdueItems(User $user, CarbonImmutable $today): array
    {
        return $this->itemList($this->whereOverdue($this->visibleItems($user), $today), fn (RequestItem $item): array => [
            'days_late' => (int) CarbonImmutable::parse($item->documentRequest->due_date->toDateString(), config('app.business_timezone'))->diffInDays($today),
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
                RequestItem::class => ['documentRequest.assignment', 'documentRequest.unit'],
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
                : $this->requestItemEscalation($escalation))->values()->all(),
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
            ->with('folder.assignment')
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
                'assignment_code' => $file->folder->assignment?->code,
                'updated_at' => $file->updated_at->toIso8601String(),
                'url' => route('berkas.show', $file),
            ])
            ->all();
    }

    /**
     * Permintaan dokumen terbuka untuk unit PIC, tenggat terdekat dulu, tanpa kode dan judul penugasan seperti H-08.
     *
     * @return list<array{id: int, number: int, due_date: string, is_past_due: bool, item_count: int, pending_count: int, overdue_count: int, url: string}>
     */
    public function unitRequests(User $user): array
    {
        if ($user->unit_id === null) {
            return [];
        }

        return DocumentRequest::query()
            ->where('unit_id', $user->unit_id)
            ->where('status', DocumentRequestStatus::Terbuka)
            ->with('items')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(function (DocumentRequest $documentRequest): array {
                $items = $documentRequest->items->each->setRelation('documentRequest', $documentRequest);

                return [
                    'id' => $documentRequest->id,
                    'number' => $documentRequest->sequence_number,
                    'due_date' => $documentRequest->due_date->toDateString(),
                    'is_past_due' => $documentRequest->isPastDue(),
                    'item_count' => $items->count(),
                    'pending_count' => $items->filter(fn (RequestItem $item): bool => $item->status->awaitsUpload())->count(),
                    'overdue_count' => $items->filter->isOverdue()->count(),
                    'url' => route('permintaan-unit.show', $documentRequest),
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
     * Slot permintaan terbuka di penugasan aktif yang boleh dilihat pengguna.
     *
     * @return Builder<RequestItem>
     */
    private function visibleItems(User $user): Builder
    {
        return RequestItem::query()->whereHas('documentRequest', fn (Builder $requests) => $requests
            ->where('status', DocumentRequestStatus::Terbuka)
            ->whereHas('assignment', fn (Builder $assignments) => $assignments
                ->where('status', AssignmentStatus::Aktif)
                // Sama dengan AssignmentPolicy::view: auditor hanya melihat penugasan tempat ia ditunjuk.
                ->unless($user->seesAllAssignments(), fn (Builder $query) => $query->whereMember($user))));
    }

    /**
     * Terlambat (KF-08): unit masih berutang unggahan dan tenggat permintaan terbuka sudah lewat.
     *
     * @param  Builder<RequestItem>  $items
     * @return Builder<RequestItem>
     */
    private function whereOverdue(Builder $items, CarbonImmutable $today): Builder
    {
        return $items
            ->whereIn('request_items.status', [RequestItemStatus::Menunggu, RequestItemStatus::PerluPerbaikan])
            ->whereHas('documentRequest', fn (Builder $requests) => $requests
                ->where('status', DocumentRequestStatus::Terbuka)
                ->whereDate('due_date', '<', $today->toDateString()));
    }

    /**
     * @param  Builder<RequestItem>  $items
     * @return Builder<RequestItem>
     */
    private function whereAwaitingReview(Builder $items): Builder
    {
        return $items->where('request_items.status', RequestItemStatus::Diunggah);
    }

    /**
     * @param  Builder<RequestItem>  $query
     * @param  callable(RequestItem): array<string, mixed>  $extra
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    private function itemList(Builder $query, callable $extra): array
    {
        $items = (clone $query)
            ->with(['documentRequest.assignment', 'documentRequest.unit'])
            ->join('document_requests', 'document_requests.id', '=', 'request_items.document_request_id')
            ->orderBy('document_requests.due_date')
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
                'assignment_code' => $item->documentRequest->assignment->code,
                'request_number' => $item->documentRequest->sequence_number,
                'unit' => $item->documentRequest->unit->name,
                'due_date' => $item->documentRequest->due_date->toDateString(),
                'url' => route('penugasan.permintaan.show', [$item->documentRequest->assignment_id, $item->document_request_id]),
                ...$extra($item),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function requestItemEscalation(Escalation $escalation): array
    {
        /** @var RequestItem $item */
        $item = $escalation->subject;
        $documentRequest = $item->documentRequest;

        return [
            'id' => $escalation->id,
            'type_label' => $escalation->type->label(),
            'name' => $item->name,
            'status_label' => $item->status->label(),
            'hold_label' => $item->status->holdLabel(),
            'assignment_code' => $documentRequest->assignment->code,
            'request_number' => $documentRequest->sequence_number,
            'unit' => $documentRequest->unit->name,
            'due_date' => $documentRequest->due_date->toDateString(),
            'charter_deadline' => $escalation->charter_deadline->toDateString(),
            'escalated_at' => $escalation->escalated_at->toIso8601String(),
            'url' => route('penugasan.permintaan.show', [$documentRequest->assignment_id, $documentRequest]),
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
            'request_number' => null,
            'unit' => $followUp->assignment->unit->name,
            'due_date' => $followUp->due_on->toDateString(),
            'charter_deadline' => $escalation->charter_deadline->toDateString(),
            'escalated_at' => $escalation->escalated_at->toIso8601String(),
            'url' => route('penugasan.show', $followUp->assignment_id),
        ];
    }
}
