<?php

namespace App\Models;

use App\Enums\RoleSlug;
use App\Enums\SharePermission;
use App\Enums\ShareStatus;
use Database\Factories\ShareFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Berbagi folder atau berkas (US-19) ke satu pengguna, satu peran, atau semua PIC satu unit. Penerima lewat peran
 * atau unit ditentukan saat akses dicek, sehingga pemegang peran atau PIC yang ditambahkan belakangan ikut menerima.
 * Akses berlaku sampai akhir tanggal kedaluwarsa (waktu yayasan). Semua kolom diisi eksplisit oleh aplikasi.
 */
class Share extends Model
{
    /** @use HasFactory<ShareFactory> */
    use HasFactory;

    /**
     * Peran yang bisa dipilih sebagai penerima. PIC Unit dibagikan per unit dan Peninjau Tamu per orang, agar tidak
     * terbuka untuk semua pemegangnya; Dewan Pengawas dan Kepala SPI sudah melihat semuanya.
     *
     * @var list<RoleSlug>
     */
    public const array RecipientRoles = [RoleSlug::AuditorSpi, RoleSlug::PengurusYayasan];

    /**
     * Peran yang bisa menerima berbagi per orang.
     *
     * @var list<RoleSlug>
     */
    public const array RecipientUserRoles = [RoleSlug::AuditorSpi, RoleSlug::PengurusYayasan, RoleSlug::PicUnit, RoleSlug::PeninjauTamu];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recipient_role' => RoleSlug::class,
            'permission' => SharePermission::class,
            'status' => ShareStatus::class,
            'allow_download' => 'boolean',
            'expires_on' => 'date',
            'decided_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function shareable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipientUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function recipientUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'recipient_unit_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sharer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Tanggal hari ini menurut waktu yayasan; share berlaku sampai akhir tanggal kedaluwarsanya.
     */
    public static function today(): string
    {
        return now(config('app.business_timezone'))->toDateString();
    }

    /**
     * Share Aktif yang belum lewat tanggal kedaluwarsanya, dicek langsung agar akses tetap berakhir walau perintah
     * terjadwal belum berjalan.
     *
     * @param  Builder<self>  $query
     */
    public function scopeRunning(Builder $query): void
    {
        $query->where('status', ShareStatus::Aktif)->whereDate('expires_on', '>=', self::today());
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [ShareStatus::Menunggu, ShareStatus::Aktif]);
    }

    /**
     * Share yang diterima pengguna: untuknya sendiri, untuk peran yang sedang dipakainya, atau untuk unitnya bila ia PIC.
     *
     * @param  Builder<self>  $query
     */
    public function scopeReceivedBy(Builder $query, User $user): void
    {
        $query->where(function (Builder $query) use ($user): void {
            $query->where('recipient_user_id', $user->id)
                ->orWhereIn('recipient_role', $user->roles->pluck('slug')->filter(fn (RoleSlug $roleSlug): bool => $user->hasRole($roleSlug))->map->value);

            if ($user->hasRole(RoleSlug::PicUnit) && $user->unit_id !== null) {
                $query->orWhere('recipient_unit_id', $user->unit_id);
            }
        });
    }

    /**
     * Share atas objek di dalam penugasan: folder penugasan itu atau berkas di salah satu foldernya.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithinAssignment(Builder $query, Assignment $assignment): void
    {
        $query->whereHasMorph('shareable', [Folder::class, File::class], function (Builder $query, string $type) use ($assignment): void {
            $type === Folder::class
                ? $query->where('assignment_id', $assignment->id)
                : $query->withTrashed()->whereRelation('folder', 'assignment_id', $assignment->id);
        });
    }

    /**
     * Objek berlabel Rahasia: folder Rahasia atau di bawahnya, berkas berlabel Rahasia, atau berkas di folder Rahasia.
     */
    public function coversConfidential(): bool
    {
        return $this->shareable instanceof Folder
            ? $this->shareable->isWithinConfidential()
            : $this->shareable->requiresEncryption();
    }

    /**
     * Pengurus Yayasan, PIC Unit, dan Peninjau Tamu berada di luar tim SPI (US-20).
     */
    public function isForOutsideSpi(): bool
    {
        return match (true) {
            $this->recipient_user_id !== null => ! $this->recipientUser->isSpiTeamMember(),
            $this->recipient_role !== null => $this->recipient_role !== RoleSlug::AuditorSpi,
            default => true,
        };
    }

    /**
     * Anggota Dewan Pengawas selain Ketua yang memutuskan pengajuan Ketua yang tidak terkait bertindak sebagai pengganti
     * Ketua yang berhalangan, dengan alasan wajib (US-20). Pengajuan Ketua sendiri diputuskan anggota lain tanpa alasan
     * pengganti (Rancangan r2 Bagian 2).
     */
    public function needsSubstituteReason(User $decider): bool
    {
        return ! $decider->isOversightChair() && ! $this->sharer->isOversightChair();
    }

    public function isForGuestReviewer(): bool
    {
        return $this->recipient_user_id !== null && $this->recipientUser->hasRole(RoleSlug::PeninjauTamu);
    }

    public function recipientLabel(): string
    {
        return match (true) {
            $this->recipient_user_id !== null => "{$this->recipientUser->name} ({$this->recipientUser->email})",
            $this->recipient_role !== null => 'Semua '.Role::query()->where('slug', $this->recipient_role)->value('name'),
            default => "Semua PIC {$this->recipientUnit->name}",
        };
    }

    /**
     * Nama objek yang dibagikan, untuk notifikasi dan antrean persetujuan.
     */
    /**
     * "folder Kas" atau "berkas LHA.pdf"; dengan $hidesName "folder Rahasia" atau "berkas Rahasia", untuk penerima
     * notifikasi yang tidak boleh melihat nama objek Rahasia.
     */
    public function shareableName(bool $hidesName = false): string
    {
        return $this->shareable instanceof Folder
            ? 'folder '.($hidesName ? 'Rahasia' : $this->shareable->name)
            : 'berkas '.($hidesName ? 'Rahasia' : $this->shareable->original_name);
    }

    public function assignment(): ?Assignment
    {
        return ($this->shareable instanceof Folder ? $this->shareable : $this->shareable->folder)->relatedAssignment();
    }

    /**
     * Mengakhiri share yang masih Menunggu atau Aktif: dicabut, atau kedaluwarsa oleh sistem.
     */
    public function end(ShareStatus $status, ?User $endedBy = null): void
    {
        $this->forceFill(['status' => $status, 'ended_by' => $endedBy?->id, 'ended_at' => now()])->save();
    }

    /**
     * @return array{shareable: string, recipient: string, permission: string, allow_download: bool, expires_on: string, status: string}
     */
    public function auditProperties(): array
    {
        return [
            'shareable' => "{$this->shareable_type}:{$this->shareable_id}",
            'recipient' => $this->recipientLabel(),
            'permission' => $this->permission->value,
            'allow_download' => $this->allow_download,
            'expires_on' => $this->expires_on->toDateString(),
            'status' => $this->status->value,
        ];
    }

    /**
     * Pengguna aktif yang saat ini menerima share ini, untuk notifikasi.
     *
     * @return Collection<int, User>
     */
    public function recipients(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->where(function (Builder $query): void {
                match (true) {
                    $this->recipient_user_id !== null => $query->whereKey($this->recipient_user_id),
                    $this->recipient_role !== null => $query->whereRelation('roles', 'slug', $this->recipient_role),
                    default => $query->where('unit_id', $this->recipient_unit_id)->whereRelation('roles', 'slug', RoleSlug::PicUnit),
                };
            })
            ->get();
    }
}
