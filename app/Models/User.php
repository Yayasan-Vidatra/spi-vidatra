<?php

namespace App\Models;

use App\Enums\RoleSlug;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Pengguna yang masuk lewat Google. Peran disimpan di role_user dan tidak diubah lewat mass assignment:
 * perubahan peran melewati alur persetujuan (US-22). `unit_id` juga tidak fillable karena
 * menentukan data unit yang dilihat PIC Unit (US-16).
 */
#[Fillable(['name', 'email', 'google_id'])]
#[Hidden(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_used_timestep'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Akun tidak memakai remember-me agar batas sesi tidak aktif (US-04) tidak terlewati.
     *
     * @var string
     */
    protected $rememberTokenName = '';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_used_timestep' => 'integer',
        ];
    }

    /**
     * Satu pengguna dapat memegang lebih dari satu peran (Rancangan r2 Bagian 2). `is_chair` menandai
     * Ketua Dewan Pengawas.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withPivot('is_chair')->withTimestamps();
    }

    /**
     * Unit PIC Unit. Peran lain tidak punya unit.
     *
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Bidang yang dipegang PIC di unitnya, termasuk yang nonaktif (US-35). Diubah lewat DivisionHolders.
     *
     * @return BelongsToMany<UnitDivision, $this>
     */
    public function divisions(): BelongsToMany
    {
        return $this->belongsToMany(UnitDivision::class)->withTimestamps();
    }

    /**
     * Pengajuan terakhir atas akun ini, untuk kolom status di H-12 (US-22).
     *
     * @return MorphOne<ApprovalRequest, $this>
     */
    public function latestApprovalRequest(): MorphOne
    {
        return $this->morphOne(ApprovalRequest::class, 'subject')->latestOfMany();
    }

    /**
     * Sesi yang masih berlaku (US-04), untuk daftar dan pencabutan sesi.
     *
     * @return HasMany<ActiveSession, $this>
     */
    public function activeSessions(): HasMany
    {
        return $this->hasMany(ActiveSession::class)->active();
    }

    /**
     * @return HasMany<ConfidentialityAcceptance, $this>
     */
    public function confidentialityAcceptances(): HasMany
    {
        return $this->hasMany(ConfidentialityAcceptance::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActiveWithRole(Builder $query, RoleSlug $roleSlug): void
    {
        $query->where('is_active', true)->whereRelation('roles', 'slug', $roleSlug);
    }

    public function hasRole(RoleSlug $roleSlug): bool
    {
        return $this->roles->contains('slug', $roleSlug);
    }

    /**
     * Dewan Pengawas (pengawas) dan Kepala SPI (pemilik ruang kerja) melihat semua penugasan, folder umum, dan isi
     * Rahasia (Rancangan r2 Bagian 4). Auditor SPI hanya penugasan tempat ia ditunjuk.
     */
    public function seesAllAssignments(): bool
    {
        return $this->hasRole(RoleSlug::DewanPengawas) || $this->hasRole(RoleSlug::KepalaSpi);
    }

    /**
     * Kepala SPI dan Auditor SPI. Berbagi ke mereka tidak butuh persetujuan Dewan Pengawas, dan hanya mereka yang
     * bisa menerima hak unggah atau kelola (US-19, US-20).
     */
    public function isSpiTeamMember(): bool
    {
        return $this->hasRole(RoleSlug::KepalaSpi) || $this->hasRole(RoleSlug::AuditorSpi);
    }

    /**
     * Dewan Pengawas yang masih boleh membuat subfolder, mengunggah, dan membuat permintaan dokumen, selama
     * config('peran.dewan_pengawas_operasional') aktif (Rancangan r2 Bagian 10.3).
     */
    public function hasOversightOperationalRights(): bool
    {
        return $this->hasRole(RoleSlug::DewanPengawas) && config('peran.dewan_pengawas_operasional');
    }

    /**
     * Ketua Dewan Pengawas, yang menyetujui perubahan peran dan reset 2FA (US-22).
     */
    public function isOversightChair(): bool
    {
        return $this->roles->contains(fn (Role $role): bool => $role->slug === RoleSlug::DewanPengawas && (bool) $role->pivot->is_chair);
    }

    /**
     * Kepala unit, misalnya Kepala Sekolah atau Ketua Harian, mewakili semua bidang di unitnya (US-37).
     */
    public function isUnitHead(): bool
    {
        return $this->divisions->contains('is_head', true);
    }

    /**
     * PIC Unit yang bekerja di Permintaan Dokumen atas nama unitnya.
     */
    public function isUnitPic(): bool
    {
        return $this->hasRole(RoleSlug::PicUnit) && $this->unit_id !== null;
    }

    /**
     * Pengurus Yayasan yang memantau Permintaan Dokumen dan hanya membacanya ber-watermark (US-48, PRD r3 A-5). Yang juga tim
     * SPI atau Dewan Pengawas memakai hak peran itu.
     */
    public function isRequestReader(): bool
    {
        return $this->hasRole(RoleSlug::PengurusYayasan)
            && config('peran.pengurus_baca_permintaan')
            && ! $this->isSpiTeamMember()
            && ! $this->seesAllAssignments();
    }

    /**
     * Melihat dan mengunggah di semua bidang unitnya (US-37). Selama Kepala SPI belum mengatur bidang (PRD r3 A-7), PIC
     * tanpa bidang diperlakukan sebagai kepala unit.
     */
    public function representsWholeUnit(): bool
    {
        return $this->isUnitHead() || ($this->divisions->isEmpty() && ! config('peran.kepala_spi_atur_bidang'));
    }

    /**
     * PIC Unit tanpa unit ditolak, karena data yang boleh ia lihat dibatasi per unit (US-16).
     */
    public function canSignIn(): bool
    {
        if (! $this->is_active || $this->roles->isEmpty()) {
            return false;
        }

        return ! $this->hasRole(RoleSlug::PicUnit) || $this->unit_id !== null;
    }

    public function requiresTwoFactor(): bool
    {
        return $this->roles->contains('requires_two_factor', true);
    }

    public function hasConfirmedTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /**
     * Versi terbaru yang sudah disetujui. Versi baru dari H-13 (US-29) membuat semua pengguna diminta menyetujuinya lagi
     * di permintaan berikutnya, termasuk yang sedang login.
     */
    public function hasAcceptedConfidentialityStatement(): bool
    {
        $statementId = ConfidentialityStatement::query()->max('id');

        return $statementId !== null && $this->confidentialityAcceptances()->where('confidentiality_statement_id', $statementId)->exists();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasRole(RoleSlug::SuperAdmin);
    }
}
