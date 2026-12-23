<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\Classification;
use App\Enums\DocumentRequestStatus;
use App\Enums\EscalationType;
use App\Enums\RequestItemStatus;
use App\Enums\RoleSlug;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\DocumentRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Ruang satu unit di dalam permintaan dokumen (US-38). due_date adalah salinan tenggat induknya (RequestBatch), agar
 * pengingat dan eskalasi bisa menyaring per ruang. assignment_id dan sequence_number hanya terisi di permintaan lama;
 * penugasan terkait selalu dibaca lewat induk.
 */
#[Fillable(['unit_id', 'due_date'])]
class DocumentRequest extends Model
{
    /**
     * Slot yang belum Diterima sekian hari kerja setelah tenggat diteruskan ke Dewan Pengawas (Piagam Pasal 17 ayat (2)).
     */
    public const int CharterEscalationWorkingDays = 10;

    /** @use HasFactory<DocumentRequestFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DocumentRequestStatus::class,
            'sequence_number' => 'integer',
            'due_date' => 'date',
            'due_date_changed_at' => 'datetime',
            'due_soon_reminded_at' => 'datetime',
            'due_today_reminded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<RequestBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(RequestBatch::class, 'request_batch_id');
    }

    /**
     * Penugasan yang terkait dengan induknya, bila ada.
     *
     * @return HasOneThrough<Assignment, RequestBatch, $this>
     */
    public function assignment(): HasOneThrough
    {
        return $this->hasOneThrough(Assignment::class, RequestBatch::class, 'id', 'id', 'request_batch_id', 'assignment_id');
    }

    /**
     * Bidang yang diminta di unit ini, termasuk yang sudah dinonaktifkan sesudahnya.
     *
     * @return BelongsToMany<UnitDivision, $this>
     */
    public function divisions(): BelongsToMany
    {
        return $this->belongsToMany(UnitDivision::class, 'document_request_division')->withTimestamps();
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Akar ruang unit, berisi satu folder per bidang yang diminta.
     *
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * Semua folder di ruang ini, termasuk akarnya.
     *
     * @return HasMany<Folder, $this>
     */
    public function folders(): HasMany
    {
        return $this->hasMany(Folder::class);
    }

    /**
     * Semua berkas di ruang ini.
     *
     * @return HasManyThrough<File, Folder, $this>
     */
    public function files(): HasManyThrough
    {
        return $this->hasManyThrough(File::class, Folder::class);
    }

    public function divisionFolder(int $unitDivisionId): Folder
    {
        return $this->folders()->where('parent_id', $this->folder_id)->where('unit_division_id', $unitDivisionId)->sole();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<RequestItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(RequestItem::class)->orderBy('sort_order');
    }

    /**
     * Daftar dokumen yang diminta, tanpa unggahan bebas.
     *
     * @return HasMany<RequestItem, $this>
     */
    public function requestedItems(): HasMany
    {
        return $this->items()->where('is_requested', true);
    }

    /**
     * PIC aktif yang menangani bidang-bidang itu di unit ini, termasuk kepala unit; tanpa pilihan, semua bidang yang
     * diminta. Setiap orang hanya muncul sekali.
     *
     * @param  list<int>|null  $divisionIds
     * @return Collection<int, User>
     */
    public function handlers(?array $divisionIds = null): Collection
    {
        $divisionIds ??= $this->divisions()->pluck('unit_divisions.id')->all();

        return $this->unit->picUsers()->with('divisions')->get()
            ->filter(fn (User $user): bool => $user->representsWholeUnit() || $user->divisions->pluck('id')->intersect($divisionIds)->isNotEmpty())
            ->values();
    }

    /**
     * PIC aktif yang mewakili semua bidang unit ini (US-37).
     *
     * @return Collection<int, User>
     */
    public function unitHeads(): Collection
    {
        return $this->unit->picUsers()->with('divisions')->get()->filter->representsWholeUnit()->values();
    }

    /**
     * Limit the query to rooms that are not read-only: without a related assignment, or with one that is not closed.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInOpenAssignment(Builder $query): void
    {
        $query->whereDoesntHave('batch.assignment', fn (Builder $assignments) => $assignments->where('status', AssignmentStatus::Ditutup));
    }

    /**
     * Limit the query to rooms whose contents the user may open, with the same rules as DocumentRequestPolicy::view
     * (PRD r3 Bagian 5).
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->seesAllAssignments()) {
            return;
        }

        $query->where(function (Builder $query) use ($user): void {
            $query->whereRaw('1 = 0');

            if ($user->hasRole(RoleSlug::AuditorSpi)) {
                $query->orWhere(fn (Builder $rooms) => $rooms
                    ->whereHas('batch', fn (Builder $batches) => $batches->visibleToAuditor($user))
                    ->where(fn (Builder $allowed) => $allowed
                        ->whereRelation('folder', 'classification', '!=', Classification::Rahasia)
                        ->orWhereHas('batch.assignment.members', fn (Builder $members) => $members
                            ->where('user_id', $user->id)
                            ->where('can_access_confidential', true))));
            }

            if ($user->isUnitPic()) {
                $query->orWhere(fn (Builder $rooms) => $rooms
                    ->where('unit_id', $user->unit_id)
                    ->unless($user->representsWholeUnit(), fn (Builder $own) => $own
                        ->whereHas('divisions', fn (Builder $divisions) => $divisions->whereKey($user->divisions->modelKeys()))));
            }

            if ($user->isRequestReader()) {
                $query->orWhereRelation('folder', 'classification', '!=', Classification::Rahasia);
            }
        });
    }

    /**
     * The moment the deadline passes: the end of the due date in the foundation's working timezone.
     */
    public function dueAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->due_date->toDateString(), config('app.business_timezone'))->endOfDay();
    }

    /**
     * Eskalasi ruang yang belum ditandai selesai ke Dewan Pengawas (US-47), untuk ruang yang tidak punya dokumen tertunggak
     * di daftarnya.
     *
     * @return MorphMany<Escalation, $this>
     */
    public function escalations(): MorphMany
    {
        return $this->morphMany(Escalation::class, 'subject')->where('type', EscalationType::PermintaanDokumen);
    }

    /**
     * Tenggat terakhir di ruang ini: tenggat permintaan, atau tenggat perbaikan dokumennya bila lebih lambat (US-45).
     */
    public function lastDueDate(): CarbonInterface
    {
        return $this->items->pluck('correction_due_date')->push($this->due_date)->filter()->max();
    }

    /**
     * Pihak yang menahan ruang yang belum selesai (UC-17): SPI bila unitnya sudah mengunggah dan tidak ada yang perlu
     * diperbaiki.
     */
    public function holdLabel(): string
    {
        $statuses = $this->items()->current()->get()->pluck('status');

        return ($statuses->isEmpty() || $statuses->contains(fn (RequestItemStatus $status): bool => $status->awaitsUpload())
            ? RequestItemStatus::Menunggu
            : RequestItemStatus::Diunggah)->holdLabel();
    }

    /**
     * The moment the current deadline was set: when it was last changed, otherwise when the request was created.
     */
    public function dueDateSetAt(): CarbonInterface
    {
        return $this->due_date_changed_at ?? $this->created_at;
    }

    public function isPastDue(?CarbonInterface $now = null): bool
    {
        return ($now ?? now())->greaterThan($this->dueAt());
    }
}
