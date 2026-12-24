<?php

namespace App\Models;

use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\RoleSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Baris log audit yang hanya bisa ditambah (US-24). Ditulis lewat AuditLogger.
 */
class AuditLog extends Model
{
    /**
     * Kunci rincian yang berisi peran aktif pelaku (US-57). Log sebelum r3 tidak memilikinya.
     */
    public const string ActiveRoleProperty = 'active_role';

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Log audit tidak bisa diubah.'));
        static::deleting(fn () => throw new LogicException('Log audit tidak bisa dihapus.'));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'action' => AuditAction::class,
            'properties' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Berkas yang dihapus tetap bisa dirujuk, jadi scope soft delete dilepas; model lain tidak punya global scope.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo()->withoutGlobalScopes();
    }

    /**
     * Penugasan tempat objek log berada, disimpan di kolom assignment_id untuk menyaring H-11 (US-26). Tidak ikut di-hash.
     */
    public static function assignmentIdFor(?Model $subject): ?int
    {
        return match (true) {
            $subject instanceof Assignment => $subject->id,
            $subject instanceof RequestBatch, $subject instanceof FollowUp => $subject->assignment_id,
            $subject instanceof Folder => $subject->relatedAssignment()?->id,
            $subject instanceof FileLink => $subject->folder->assignment_id,
            $subject instanceof File => self::assignmentIdOfFolder($subject->folder_id),
            $subject instanceof DocumentRequest => $subject->batch->assignment_id,
            $subject instanceof RequestItem => $subject->documentRequest?->batch->assignment_id,
            $subject instanceof Share => self::assignmentIdFor($subject->shareable()->withoutGlobalScopes()->first()),
            $subject instanceof ApprovalRequest => self::assignmentIdFor($subject->subject),
            default => null,
        };
    }

    public static function assignmentIdOfFolder(mixed $folderId): ?int
    {
        return $folderId === null ? null : Folder::query()->find($folderId)?->relatedAssignment()?->id;
    }

    /**
     * Log yang boleh dilihat di H-11 (US-26, r2 Bagian 4): Dewan Pengawas semua; Kepala SPI semua log penugasan, folder
     * umum (Regulasi dan Templat), dan permintaan dokumen; Auditor SPI log penugasan tempat ia ditunjuk; Super Admin hanya
     * log sistem.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match (true) {
            $user->hasRole(RoleSlug::DewanPengawas) => null,
            $user->hasRole(RoleSlug::KepalaSpi) => $query->where(fn (Builder $query) => $query
                ->whereNotNull('assignment_id')
                ->orWhere(fn (Builder $query) => $query->aboutGeneralFolders())
                ->orWhere(fn (Builder $query) => $query->aboutDocumentRequests())),
            $user->hasRole(RoleSlug::AuditorSpi) => $query->whereIn('assignment_id', AssignmentMember::query()->where('user_id', $user->id)->select('assignment_id')),
            $user->hasRole(RoleSlug::SuperAdmin) => $query->system(),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * Log folder umum di luar penugasan dan berkas di dalamnya, termasuk berkas yang sudah dihapus permanen (dikenali
     * dari folder_id di rinciannya).
     *
     * @param  Builder<self>  $query
     */
    public function scopeAboutGeneralFolders(Builder $query): void
    {
        $query->aboutFolders(Folder::query()->general()->select('id'));
    }

    /**
     * Log permintaan dokumen, termasuk yang tidak terkait penugasan: induk, ruang unit, dokumen, folder, dan berkasnya.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAboutDocumentRequests(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereIn('subject_type', array_map(
                fn (string $model): string => (new $model)->getMorphClass(),
                [RequestBatch::class, DocumentRequest::class, RequestItem::class],
            ))
            ->orWhere(fn (Builder $query) => $query->aboutFolders(Folder::query()->whereNotNull('document_request_id')->select('id'))));
    }

    /**
     * @param  Builder<self>  $query
     * @param  Builder<Folder>  $folderIds
     */
    public function scopeAboutFolders(Builder $query, Builder $folderIds): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('subject_type', (new Folder)->getMorphClass())->whereIn('subject_id', $folderIds))
            ->orWhere(fn (Builder $query) => $query->where('subject_type', (new File)->getMorphClass())->where(fn (Builder $query) => $query
                ->whereIn('subject_id', File::withTrashed()->whereIn('folder_id', $folderIds)->select('id'))
                ->orWhereIn('properties->folder_id', $folderIds))));
    }

    /**
     * Log sistem untuk Super Admin: akun, peran, login, sesi, reset darurat, log itu sendiri, cadangan, pengaturan H-13, dan pengajuan
     * perubahan akun dan pengaturan; tanpa log berkas, folder, atau penugasan.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSystem(Builder $query): void
    {
        $accountChangeTypes = array_map(
            fn (ApprovalType $type): string => $type->value,
            array_filter(ApprovalType::cases(), fn (ApprovalType $type): bool => $type->isSystemChange()),
        );

        $query->where(fn (Builder $query) => $query
            ->where('action', 'like', 'akun.%')
            ->orWhere('action', 'like', 'log.%')
            ->orWhere('action', 'like', 'cadangan.%')
            ->orWhere('action', 'like', 'pengaturan.%')
            ->orWhere(fn (Builder $query) => $query->where('action', 'like', 'persetujuan.%')->whereIn('properties->type', array_values($accountChangeTypes))));
    }

    /**
     * Hash this row from its stored values and the previous row's hash.
     *
     * Kunci JSON diurutkan agar hash yang dihitung ulang dari baris di MySQL tetap sama,
     * karena MySQL menata ulang urutan kunci di kolom JSON.
     */
    public function calculateHash(): string
    {
        $payload = [
            'previous_hash' => $this->previous_hash,
            'occurred_at' => $this->occurred_at?->format('Y-m-d H:i:s'),
            'user_id' => $this->user_id,
            'action' => $this->action?->value,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'properties' => $this->properties === null ? null : self::sortKeysRecursively($this->properties),
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function sortKeysRecursively(array $values): array
    {
        if (! array_is_list($values)) {
            ksort($values);
        }

        return array_map(
            fn (mixed $value): mixed => is_array($value) ? self::sortKeysRecursively($value) : $value,
            $values,
        );
    }
}
