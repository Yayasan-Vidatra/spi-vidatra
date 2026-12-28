<?php

namespace App\Models;

use App\Enums\Classification;
use App\Enums\FolderPurpose;
use Database\Factories\FolderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Folder penugasan (assignment_id terisi), folder di ruang permintaan dokumen (document_request_id terisi), atau folder
 * umum (keduanya kosong, lihat isGeneral()). Semua kolom diisi eksplisit oleh aplikasi; label, kunci, dan induk tidak
 * boleh diatur lewat mass assignment.
 */
class Folder extends Model
{
    /** @use HasFactory<FolderFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'classification' => Classification::class,
            'is_locked' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Assignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsTo<FolderTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(FolderTemplate::class, 'folder_template_id');
    }

    /**
     * Ruang unit permintaan dokumen tempat folder ini berada; kosong untuk folder penugasan dan folder umum.
     *
     * @return BelongsTo<DocumentRequest, $this>
     */
    public function documentRequest(): BelongsTo
    {
        return $this->belongsTo(DocumentRequest::class);
    }

    /**
     * Bidang pemilik folder di ruang permintaan; kosong untuk akar ruang.
     *
     * @return BelongsTo<UnitDivision, $this>
     */
    public function division(): BelongsTo
    {
        return $this->belongsTo(UnitDivision::class, 'unit_division_id');
    }

    /**
     * @return HasMany<File, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(File::class);
    }

    /**
     * Tautan bukti ke dokumen unit di folder penugasan ini (US-51).
     *
     * @return HasMany<FileLink, $this>
     */
    public function fileLinks(): HasMany
    {
        return $this->hasMany(FileLink::class);
    }

    /**
     * Folder umum (Regulasi dan Templat): di luar penugasan dan bukan bagian ruang permintaan dokumen.
     */
    public function isGeneral(): bool
    {
        return $this->assignment_id === null && $this->document_request_id === null;
    }

    /**
     * SQL counterpart of isGeneral().
     *
     * @param  Builder<self>  $query
     */
    public function scopeGeneral(Builder $query): void
    {
        $query->whereNull('assignment_id')->whereNull('document_request_id');
    }

    /**
     * Folder di ruang permintaan dokumen: akar ruang unit, folder bidang, atau folder buatan di dalamnya (US-41).
     */
    public function isRequestFolder(): bool
    {
        return $this->document_request_id !== null;
    }

    /**
     * Folder baku penugasan, folder umum yang dibuat seeder, serta akar ruang dan folder bidang permintaan dokumen tidak
     * bisa diubah nama, dipindah, atau diarsipkan, karena modul lain bergantung padanya.
     */
    public function isProtected(): bool
    {
        return $this->folder_template_id !== null
            || ($this->parent_id === null && $this->assignment_id === null)
            || ($this->isRequestFolder() && $this->parent->parent_id === null);
    }

    /**
     * Folder "02 Permintaan Dokumen" sebuah penugasan, atau folder di dalamnya.
     */
    public function isWithinRequestsFolder(): bool
    {
        for ($folder = $this; $folder !== null; $folder = $folder->parent) {
            if ($folder->template?->purpose === FolderPurpose::PermintaanDokumen) {
                return true;
            }
        }

        return false;
    }

    /**
     * Penugasan tempat folder ini berada, atau penugasan yang terkait dengan permintaan dokumennya.
     */
    public function relatedAssignment(): ?Assignment
    {
        return $this->isRequestFolder() ? $this->documentRequest->batch->assignment : $this->assignment;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Whether this folder or any of its ancestors is labelled Rahasia.
     */
    public function isWithinConfidential(): bool
    {
        for ($folder = $this; $folder !== null; $folder = $folder->parent) {
            if ($folder->classification === Classification::Rahasia) {
                return true;
            }
        }

        return false;
    }

    /**
     * Subquery of the ids of every folder labelled Rahasia and every folder beneath one, the SQL
     * counterpart of isWithinConfidential().
     */
    public static function confidentialFolderIdsSql(): string
    {
        return sprintf(
            "(with recursive confidential_folders (id) as (select id from folders where classification = '%s'"
            .' union all select folders.id from folders inner join confidential_folders on folders.parent_id = confidential_folders.id)'
            .' select id from confidential_folders)',
            Classification::Rahasia->value,
        );
    }

    /**
     * Whether this folder is the given folder or lies somewhere beneath it.
     */
    public function isSameOrDescendantOf(self $folder): bool
    {
        for ($current = $this; $current !== null; $current = $current->parent) {
            if ($current->is($folder)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Collect this folder and every folder beneath it.
     *
     * @return Collection<int, self>
     */
    public function selfAndDescendants(): Collection
    {
        $folders = collect([$this]);

        foreach ($this->children()->get() as $child) {
            $folders = $folders->merge($child->selfAndDescendants());
        }

        return $folders;
    }
}
