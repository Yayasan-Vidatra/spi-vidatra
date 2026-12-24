<?php

namespace App\Models;

use App\Enums\Classification;
use App\Enums\EncryptionSyncStatus;
use App\Enums\RoleSlug;
use Carbon\CarbonInterface;
use Database\Factories\FileFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Berkas di sebuah folder (US-09). Isi, ukuran, hash, dan status pindai ada per versi di FileVersion.
 * Berkas yang dihapus masuk Tempat Sampah lewat soft delete (US-13). Semua kolom diisi eksplisit oleh
 * aplikasi; tidak ada mass assignment.
 */
class File extends Model
{
    /**
     * Relasi yang dimuat bersama berkas agar asal-usul salinan lama di "04 Bukti Unit" bisa ditampilkan tanpa N+1.
     *
     * @var list<string>
     */
    public const array EvidenceSourceRelations = [
        'evidenceSource.documentRequest.batch.assignment',
        'evidenceSource.acceptedVersion.uploader:id,name',
        'evidenceSource.evidenceVersion.uploader:id,name',
        'evidenceSource.reviewer:id,name',
    ];

    public const string LinkedMessage = 'Dokumen ini ditautkan sebagai bukti di penugasan, sehingga tidak bisa dihapus.';

    /** @use HasFactory<FileFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * Penjaga terakhir untuk semua jalur, ke Tempat Sampah maupun permanen: berkas yang ditautkan tidak pernah dihapus (US-52).
     */
    protected static function booted(): void
    {
        static::deleting(function (File $file): void {
            // Berkasnya dikunci dulu, seperti saat ditautkan, lalu tautannya dibaca dengan kunci sehingga yang baru
            // di-commit ikut terlihat.
            File::withTrashed()->whereKey($file->id)->lockForUpdate()->value('id');

            if ($file->links()->sharedLock()->exists()) {
                throw ValidationException::withMessages(['file' => self::LinkedMessage]);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'classification' => Classification::class,
            'encryption_pending_since' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * @return BelongsTo<FileVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(FileVersion::class, 'current_version_id');
    }

    /**
     * @return HasMany<FileVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(FileVersion::class);
    }

    /**
     * Slot permintaan yang versi diterimanya disalin menjadi berkas ini di "04 Bukti Unit", sebelum bukti ditautkan (US-53).
     *
     * @return HasOne<RequestItem, $this>
     */
    public function evidenceSource(): HasOne
    {
        return $this->hasOne(RequestItem::class, 'evidence_file_id');
    }

    /**
     * Tautan bukti ke versi mana pun dari berkas ini (US-51).
     *
     * @return HasMany<FileLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(FileLink::class);
    }

    /**
     * Baris permintaan yang memakai berkas ini, untuk berkas di ruang permintaan dokumen.
     *
     * @return HasOne<RequestItem, $this>
     */
    public function requestItem(): HasOne
    {
        return $this->hasOne(RequestItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Saat berkas di Tempat Sampah boleh dihapus permanen: tanggal hapus + masa simpan (F-12 r2).
     */
    public function readyForPurgeAt(): ?CarbonInterface
    {
        return $this->deleted_at?->copy()->addDays(config('berkas.trash_retention_days'));
    }

    public function isReadyForPurge(): bool
    {
        return $this->trashed() && ! $this->readyForPurgeAt()->isFuture();
    }

    /**
     * Semua versinya diunggah pengguna itu, dan sebagai dokumen permintaan belum pernah Diterima, sehingga boleh ia hapus
     * atau rapikan sendiri. Versi yang pernah diterima tetap tersimpan (US-45).
     */
    public function isUntouchedUploadOf(User $user): bool
    {
        return $this->requestItem?->accepted_version_id === null
            && ! $this->versions()->where('uploaded_by', '!=', $user->id)->exists();
    }

    /**
     * Isi berkas berlabel Rahasia, atau berkas mana pun di bawah folder Rahasia, disimpan terenkripsi (US-12).
     */
    public function requiresEncryption(): bool
    {
        return $this->classification === Classification::Rahasia || $this->folder->isWithinConfidential();
    }

    /**
     * Whether the version's stored content still has to be encrypted or decrypted to follow the label.
     */
    public function encryptionSyncStatusOf(FileVersion $version): ?EncryptionSyncStatus
    {
        $mustBeEncrypted = $this->requiresEncryption();

        if ($version->is_encrypted === $mustBeEncrypted) {
            return null;
        }

        return $mustBeEncrypted ? EncryptionSyncStatus::MenungguEnkripsi : EncryptionSyncStatus::MenungguDekripsi;
    }

    /**
     * The pending change for the file as a whole, when any of its versions does not follow the label yet.
     * Needs the versions relation, which may be loaded with only id, file_id, and is_encrypted.
     */
    public function encryptionSyncStatus(): ?EncryptionSyncStatus
    {
        foreach ($this->versions as $version) {
            if (($status = $this->encryptionSyncStatusOf($version)) !== null) {
                return $status;
            }
        }

        return null;
    }

    /**
     * Limit the query to files, including trashed ones, with a version whose stored content does not
     * follow the label yet; the SQL counterpart of encryptionSyncStatus().
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithEncryptionMismatch(Builder $query): void
    {
        $confidentialFolders = 'files.folder_id in '.Folder::confidentialFolderIdsSql();

        $query->where(fn (Builder $mismatch) => $mismatch
            ->where(fn (Builder $mustBeEncrypted) => $mustBeEncrypted
                ->where(fn (Builder $confidential) => $confidential
                    ->where('files.classification', Classification::Rahasia->value)
                    ->orWhereRaw($confidentialFolders))
                ->whereHas('versions', fn (Builder $versions) => $versions->where('is_encrypted', false)))
            ->orWhere(fn (Builder $mustBePlain) => $mustBePlain
                ->where('files.classification', '!=', Classification::Rahasia->value)
                ->whereRaw('not ('.$confidentialFolders.')')
                ->whereHas('versions', fn (Builder $versions) => $versions->where('is_encrypted', true))));
    }

    /**
     * Limit the query to files the user may view, with the same rules as FilePolicy::view, applied in SQL
     * so that search and lists never load files the user cannot see (US-14).
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->seesAllAssignments()) {
            return;
        }

        $memberAssignments = fn (bool $confidentialOnly) => fn (QueryBuilder $members) => $members
            ->select('assignment_id')
            ->from('assignment_members')
            ->where('user_id', $user->id)
            ->when($confidentialOnly, fn (QueryBuilder $members) => $members->where('can_access_confidential', true));

        $isNotConfidential = fn (Builder $files) => $files
            ->where('files.classification', '!=', Classification::Rahasia->value)
            ->whereRaw('files.folder_id not in '.Folder::confidentialFolderIdsSql());

        $query->where(function (Builder $visible) use ($user, $memberAssignments, $isNotConfidential): void {
            $visible->whereRaw('1 = 0');

            if ($user->hasRole(RoleSlug::AuditorSpi)) {
                $visible
                    // Penugasan tempat ia ditunjuk: semua isinya jika diberi akses Rahasia, selain itu tanpa yang Rahasia.
                    ->orWhere(fn (Builder $assignmentFiles) => $assignmentFiles
                        ->whereHas('folder', fn (Builder $folders) => $folders->whereIn('assignment_id', $memberAssignments(false)))
                        ->where(fn (Builder $allowed) => $allowed
                            ->whereHas('folder', fn (Builder $folders) => $folders->whereIn('assignment_id', $memberAssignments(true)))
                            ->orWhere($isNotConfidential)))
                    // Folder umum: semua kecuali yang Rahasia.
                    ->orWhere(fn (Builder $generalFiles) => $generalFiles
                        ->whereHas('folder', fn (Builder $folders) => $folders->general())
                        ->where($isNotConfidential))
                    // Permintaan dokumen yang boleh ia lihat; isi Rahasia mengikuti akses Rahasia di penugasan terkait.
                    ->orWhere(fn (Builder $requestFiles) => $requestFiles
                        ->whereHas('folder.documentRequest.batch', fn (Builder $batches) => $batches->visibleToAuditor($user))
                        ->where(fn (Builder $allowed) => $allowed
                            ->whereHas('folder.documentRequest.batch', fn (Builder $batches) => $batches->whereIn('assignment_id', $memberAssignments(true)))
                            ->orWhere($isNotConfidential)));
            }

            // PIC: dokumen unitnya sendiri di bidangnya, termasuk yang Rahasia (PRD r3 Bagian 5).
            if ($user->isUnitPic()) {
                $visible->orWhereHas('folder', fn (Builder $folders) => $folders
                    ->whereRelation('documentRequest', 'unit_id', $user->unit_id)
                    ->unless($user->representsWholeUnit(), fn (Builder $own) => $own->whereIn('unit_division_id', $user->divisions->modelKeys())));
            }
        });
    }

    /**
     * The name, or the first of "<name> (2).<ext>", "<name> (3).<ext>", … not used by another active file in the folder.
     * Files in the trash do not hold their name (US-13).
     */
    public static function availableName(int $folderId, string $name, ?int $exceptFileId = null): string
    {
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $candidate = $name;

        for ($suffix = 2; self::query()->where('folder_id', $folderId)->where('original_name', $candidate)->whereKeyNot($exceptFileId ?? 0)->exists(); $suffix++) {
            $candidate = "{$stem} ({$suffix}).{$extension}";
        }

        return $candidate;
    }

    /**
     * Nama dari browser hanya dipakai sebagai label: buang path dan karakter kontrol agar aman
     * dipakai di header Content-Disposition dan tampilan.
     */
    public static function normalizeName(string $clientName): string
    {
        $name = Str::afterLast(str_replace('\\', '/', $clientName), '/');

        return trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '');
    }
}
