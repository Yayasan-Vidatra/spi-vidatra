<?php

namespace App\Models;

use App\Enums\EscalationType;
use App\Enums\RequestItemStatus;
use App\Services\UploadRules;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\RequestItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Satu dokumen di ruang unit: dokumen yang diminta SPI (slot, is_requested) atau unggahan bebas unit (US-41). Setiap berkas
 * di ruang permintaan punya satu baris, sehingga bisa diperiksa. Status, berkas, dan hasil periksa
 * diisi oleh aplikasi, bukan dari input pengguna.
 */
#[Fillable(['name', 'description', 'accepted_extensions'])]
class RequestItem extends Model
{
    /**
     * Catatan sistem saat unggahan terdeteksi virus (US-16); disimpan di system_note, bukan reviewer_note.
     */
    public const string InfectedSystemNote = 'Berkas terdeteksi virus dan dikarantina. Unggah ulang berkas yang bersih.';

    /** @use HasFactory<RequestItemFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accepted_extensions' => 'array',
            'status' => RequestItemStatus::class,
            'is_requested' => 'boolean',
            'sort_order' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'correction_due_date' => 'date',
            'correction_due_date_set_at' => 'datetime',
            'correction_due_soon_reminded_at' => 'datetime',
            'correction_due_today_reminded_at' => 'datetime',
            'evidence_link_pending_since' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<DocumentRequest, $this>
     */
    public function documentRequest(): BelongsTo
    {
        return $this->belongsTo(DocumentRequest::class);
    }

    /**
     * Berkas dokumen ini di folder bidangnya; setiap unggahan ulang menjadi versi baru berkas ini. Kosong bila berkasnya di
     * Tempat Sampah.
     *
     * @return BelongsTo<File, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    /**
     * Bidang yang diminta mengunggah dokumen ini.
     *
     * @return BelongsTo<UnitDivision, $this>
     */
    public function division(): BelongsTo
    {
        return $this->belongsTo(UnitDivision::class, 'unit_division_id');
    }

    /**
     * Salinan lama di "04 Bukti Unit", dari sebelum bukti ditautkan (US-53).
     *
     * @return BelongsTo<File, $this>
     */
    public function evidenceFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'evidence_file_id');
    }

    /**
     * Versi yang terakhir diterima auditor; versi ini yang ditautkan sebagai bukti (US-53).
     *
     * @return BelongsTo<FileVersion, $this>
     */
    public function acceptedVersion(): BelongsTo
    {
        return $this->belongsTo(FileVersion::class, 'accepted_version_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Eskalasi dokumen ke Dewan Pengawas bila belum Diterima 10 hari kerja setelah tenggatnya (F-21); paling banyak satu yang
     * masih Diteruskan.
     *
     * @return MorphMany<Escalation, $this>
     */
    public function escalations(): MorphMany
    {
        return $this->morphMany(Escalation::class, 'subject')->where('type', EscalationType::PermintaanDokumen);
    }

    /**
     * Limit the query to rows that still have something to show: requested documents, and free uploads whose file is not
     * in the trash.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('is_requested', true)
            ->orWhereHas('file'));
    }

    /**
     * Limit the query to documents that have a deadline: requested ones, and any that was reopened with its own.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithDeadline(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('request_items.is_requested', true)
            ->orWhereNotNull('request_items.correction_due_date'));
    }

    /**
     * Limit the query to documents whose deadline (dueDate) falls before the date.
     *
     * @param  Builder<self>  $query
     */
    public function scopeDueBefore(Builder $query, string $date): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereDate('request_items.correction_due_date', '<', $date)
            ->orWhere(fn (Builder $query) => $query
                ->whereNull('request_items.correction_due_date')
                ->whereHas('documentRequest', fn (Builder $requests) => $requests->whereDate('due_date', '<', $date))));
    }

    /**
     * Format groups an auditor may choose for a slot: those in config whose extensions are all allowed uploads.
     *
     * @return array<string, array{label: string, extensions: list<string>}>
     */
    public static function formatGroups(): array
    {
        $allowedExtensions = app(UploadRules::class)->allowedExtensions();

        return array_filter(
            config('berkas.request_format_groups'),
            fn (array $group): bool => array_diff($group['extensions'], $allowedExtensions) === [],
        );
    }

    /**
     * @param  list<string>  $groupKeys
     * @return list<string>
     */
    public static function extensionsForGroups(array $groupKeys): array
    {
        $groups = self::formatGroups();

        return array_values(array_unique(array_merge(
            ...array_map(fn (string $key): array => $groups[$key]['extensions'], $groupKeys),
        )));
    }

    /**
     * Labels of the format groups this slot accepts, for display.
     *
     * @return list<string>
     */
    public function acceptedFormatLabels(): array
    {
        return array_values(array_map(
            fn (array $group): string => $group['label'],
            array_filter(
                config('berkas.request_format_groups'),
                fn (array $group): bool => array_intersect($group['extensions'], $this->accepted_extensions) !== [],
            ),
        ));
    }

    /**
     * The name of the slot file for an upload with the given extension: the document name, so every
     * re-upload stays one file whatever the unit named it, with the extension of the latest version.
     */
    public function slotFileName(string $extension): string
    {
        return $this->name.'.'.strtolower($extension);
    }

    /**
     * Versi yang isinya ada di salinan lama itu; bisa lebih lama dari versi yang terakhir diterima.
     *
     * @return BelongsTo<FileVersion, $this>
     */
    public function evidenceVersion(): BelongsTo
    {
        return $this->belongsTo(FileVersion::class, 'evidence_version_id');
    }

    /**
     * Origin of an old copy in "04 Bukti Unit" for H-05 and H-06, e.g. "Disalin dari Permintaan 02 · diunggah
     * <PIC> · diterima <auditor>". Needs File::EvidenceSourceRelations loaded.
     */
    public function evidenceProvenance(): string
    {
        return sprintf(
            'Disalin dari %s · diunggah %s · %s',
            $this->documentRequest->batch->unitFacingName(),
            ($this->evidenceVersion ?? $this->acceptedVersion)->uploader->name,
            match (true) {
                // Sesudah dibuka lagi, pemeriksa terakhir bukan lagi yang menerima.
                $this->status !== RequestItemStatus::Diterima => 'dibuka lagi untuk diperbaiki',
                $this->evidence_version_id !== null && $this->evidence_version_id !== $this->accepted_version_id => 'versi yang lebih baru sudah diterima',
                default => "diterima {$this->reviewer->name}",
            },
        );
    }

    /**
     * Diterima, but the related assignment could not take the link to the accepted version in "04 Bukti Unit" yet (US-53).
     */
    public function isEvidenceLinkPending(): bool
    {
        return $this->status === RequestItemStatus::Diterima && $this->evidence_link_pending_since !== null;
    }

    /**
     * Tenggat perbaikan dokumen yang dibuka lagi (US-45), atau tenggat permintaannya.
     */
    public function dueDate(): CarbonInterface
    {
        return $this->correction_due_date ?? $this->documentRequest->due_date;
    }

    /**
     * The moment this document's deadline passes: the end of the due date in the foundation's working timezone.
     */
    public function dueAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->dueDate()->toDateString(), config('app.business_timezone'))->endOfDay();
    }

    /**
     * Penerima hasil periksa (US-44): pengunggah versi terkini dan kepala unit; orang yang sama hanya sekali.
     *
     * @return Collection<int, User>
     */
    public function reviewRecipients(): Collection
    {
        return $this->documentRequest->unitHeads()->push($this->file->currentVersion->uploader)->filter->is_active->unique('id')->values();
    }

    /**
     * Whether the latest upload arrived after the deadline ("diunggah terlambat").
     */
    public function isSubmittedLate(): bool
    {
        return $this->submitted_at !== null && $this->submitted_at->greaterThan($this->dueAt());
    }

    /**
     * Terlambat (KF-08): the unit still owes a document that has a deadline, and it has passed. SQL counterpart:
     * DashboardSections::whereOverdue().
     */
    public function isOverdue(?CarbonInterface $now = null): bool
    {
        return ($this->is_requested || $this->correction_due_date !== null)
            && $this->status->awaitsUpload()
            && ($now ?? now())->greaterThan($this->dueAt());
    }
}
