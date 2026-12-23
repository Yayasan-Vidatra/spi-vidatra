<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\Classification;
use App\Enums\DocumentRequestStatus;
use App\Enums\FolderPurpose;
use App\Enums\RoleSlug;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\RequestBatchFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\Gate;

/**
 * Permintaan dokumen ke satu atau banyak unit (US-38), dengan satu tenggat. Setiap unit bekerja di ruangnya sendiri
 * (DocumentRequest). Semua kolom diisi eksplisit oleh aplikasi; tidak ada mass assignment.
 */
class RequestBatch extends Model
{
    /** @use HasFactory<RequestBatchFactory> */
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
            'due_date' => 'date',
        ];
    }

    /**
     * Penugasan terkait; boleh kosong.
     *
     * @return BelongsTo<Assignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Satu ruang per unit yang diminta.
     *
     * @return HasMany<DocumentRequest, $this>
     */
    public function documentRequests(): HasMany
    {
        return $this->hasMany(DocumentRequest::class);
    }

    /**
     * @return HasManyThrough<RequestItem, DocumentRequest, $this>
     */
    public function items(): HasManyThrough
    {
        return $this->hasManyThrough(RequestItem::class, DocumentRequest::class);
    }

    /**
     * Penugasan terkait yang ditutup membuat permintaannya baca saja.
     */
    public function isReadOnly(): bool
    {
        return (bool) $this->assignment?->isClosed();
    }

    public function isPastDue(?CarbonInterface $now = null): bool
    {
        return ($now ?? now())->greaterThan(CarbonImmutable::parse($this->due_date->toDateString(), config('app.business_timezone'))->endOfDay());
    }

    /**
     * Nama tanpa kode penugasan. Nama permintaan lama memuat kode itu ("Permintaan 01 · 2026-03-SMP-KAS"), sedangkan kode
     * dan judul penugasan tidak ditampilkan ke unit.
     */
    public function unitFacingName(): string
    {
        return $this->assignment === null ? $this->name : str_replace(" · {$this->assignment->code}", '', $this->name);
    }

    public function nameFor(User $user): string
    {
        return $user->isSpiTeamMember() || $user->seesAllAssignments() || $user->isRequestReader() ? $this->name : $this->unitFacingName();
    }

    /**
     * Auditor melihat permintaan buatannya dan yang terkait penugasan tempat ia ditunjuk, atau semuanya bila
     * config('peran.auditor_lihat_semua_permintaan') aktif (PRD r3 A-6).
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleToAuditor(Builder $query, User $auditor): void
    {
        if (config('peran.auditor_lihat_semua_permintaan')) {
            // Syarat yang selalu benar: grup orWhere tanpa isi dibuang Eloquent.
            $query->whereNotNull('request_batches.id');

            return;
        }

        $query->where(fn (Builder $query) => $query
            ->where('created_by', $auditor->id)
            ->orWhereHas('assignment', fn (Builder $assignments) => $assignments->whereMember($auditor)));
    }

    /**
     * Penugasan yang boleh dikaitkan pengguna ke permintaan baru: Kepala SPI semua yang aktif, auditor yang aktif tempat ia
     * ditunjuk. Folder 02 yang Rahasia membuat isinya Rahasia, jadi auditor perlu akses Rahasia di penugasan itu.
     *
     * @return Collection<int, Assignment>
     */
    public static function linkableAssignments(User $user): Collection
    {
        return Assignment::query()
            ->where('status', AssignmentStatus::Aktif)
            ->unless($user->hasRole(RoleSlug::KepalaSpi), fn (Builder $query) => $query->whereMember($user))
            ->orderByDesc('year')
            ->orderByDesc('sequence_number')
            ->get()
            ->filter(fn (Assignment $assignment): bool => $assignment->standardFolder(FolderPurpose::PermintaanDokumen)?->classification !== Classification::Rahasia
                || Gate::forUser($user)->allows('accessConfidential', $assignment))
            ->values();
    }

    /**
     * Limit the query to requests the user may open, with the same rules as RequestBatchPolicy::view.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->seesAllAssignments()) {
            return;
        }

        $query->where(function (Builder $query) use ($user): void {
            $query->whereHas('documentRequests', fn (Builder $rooms) => $rooms->visibleTo($user));

            // Ruang Rahasia tetap terhitung di kartunya walau isinya tidak bisa dibuka auditor.
            if ($user->hasRole(RoleSlug::AuditorSpi)) {
                $query->orWhere(fn (Builder $batches) => $batches->visibleToAuditor($user));
            }
        });
    }
}
