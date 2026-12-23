<?php

namespace App\Models;

use App\Enums\EscalationType;
use App\Enums\RequestItemStatus;
use App\Services\UploadRules;
use Carbon\CarbonInterface;
use Database\Factories\RequestItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Satu dokumen di ruang unit: dokumen yang diminta SPI (slot, is_requested) atau unggahan bebas unit (US-41). Setiap berkas
 * di ruang permintaan punya satu baris, sehingga bisa diperiksa. Status, berkas, hasil periksa, dan salinan di
 * "04 Bukti Unit" diisi oleh aplikasi, bukan dari input pengguna.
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
            'evidence_copy_pending_since' => 'datetime',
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
     * Salinan versi yang diterima di "04 Bukti Unit".
     *
     * @return BelongsTo<File, $this>
     */
    public function evidenceFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'evidence_file_id');
    }

    /**
     * Versi berkas slot yang diterima auditor; hanya versi ini yang disalin ke "04 Bukti Unit" (US-17).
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
     * Eskalasi slot ke Dewan Pengawas bila belum Diterima 10 hari kerja setelah tenggat (F-21); paling banyak satu.
     *
     * @return MorphOne<Escalation, $this>
     */
    public function escalation(): MorphOne
    {
        return $this->morphOne(Escalation::class, 'subject')->where('type', EscalationType::PermintaanDokumen);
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
     * The name of the copy in "04 Bukti Unit" before any " (2)" suffix: the unit code and the document name,
     * with the extension of the accepted version's file.
     */
    public function evidenceFileName(): string
    {
        return $this->documentRequest->unit->code.' - '.$this->name.'.'.strtolower(pathinfo($this->file->original_name, PATHINFO_EXTENSION));
    }

    /**
     * Origin of the copy in "04 Bukti Unit" for H-05 and H-06, e.g. "Disalin dari Permintaan 02 · diunggah
     * <PIC> · diterima <auditor>". Needs documentRequest.batch, acceptedVersion.uploader, and reviewer loaded.
     */
    public function evidenceProvenance(): string
    {
        return sprintf(
            'Disalin dari %s · diunggah %s · diterima %s',
            $this->documentRequest->batch->unitFacingName(),
            $this->acceptedVersion->uploader->name,
            $this->reviewer->name,
        );
    }

    /**
     * Diterima, but the copy job has not placed the accepted version in "04 Bukti Unit" yet ("salinan ke 04 tertunda").
     * Requests without a related assignment have no folder 04, so nothing is copied.
     */
    public function isEvidenceCopyPending(): bool
    {
        return $this->status === RequestItemStatus::Diterima
            && $this->documentRequest->batch->assignment_id !== null
            && $this->evidence_version_id !== $this->accepted_version_id;
    }

    /**
     * Whether the latest upload arrived after the deadline ("diunggah terlambat").
     */
    public function isSubmittedLate(): bool
    {
        return $this->submitted_at !== null && $this->submitted_at->greaterThan($this->documentRequest->dueAt());
    }

    /**
     * Terlambat (KF-08): the unit still owes a requested document and the deadline has passed.
     */
    public function isOverdue(?CarbonInterface $now = null): bool
    {
        return $this->is_requested && $this->status->awaitsUpload() && $this->documentRequest->isPastDue($now);
    }
}
