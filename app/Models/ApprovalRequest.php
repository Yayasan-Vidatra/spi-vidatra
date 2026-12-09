<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\SettingType;
use App\Services\SettingChanges;
use Database\Factories\ApprovalRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Pengajuan yang menunggu persetujuan Dewan Pengawas di H-09 (Langkah 4a). Objeknya akun (perubahan akun), penugasan
 * (buka kunci), berkas (hapus), atau tidak ada (penerima hash log, pengaturan). Semua kolom diisi eksplisit oleh aplikasi.
 */
class ApprovalRequest extends Model
{
    /** @use HasFactory<ApprovalRequestFactory> */
    use HasFactory;

    public const int ValidDays = 7;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ApprovalType::class,
            'status' => ApprovalStatus::class,
            'payload' => 'array',
            'expires_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * Berkas yang diajukan hapus permanen ada di Tempat Sampah, jadi scope soft delete dilepas; model lain tidak punya
     * global scope.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo()->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Pengajuan Menunggu yang belum lewat batas waktunya.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingDecision(Builder $query): void
    {
        $query->where('status', ApprovalStatus::Menunggu)->where('expires_at', '>', now());
    }

    /**
     * Whether the subject has a pending request of this type, to hide the request button and show its status.
     */
    public static function isPendingFor(ApprovalType $type, Model $subject): bool
    {
        return self::query()->awaitingDecision()->where('type', $type)->whereMorphedTo('subject', $subject)->exists();
    }

    public function isAwaitingDecision(): bool
    {
        return $this->status === ApprovalStatus::Menunggu && $this->expires_at->isFuture();
    }

    /**
     * Ketua memutuskan; anggota lain yang memutuskan padahal Ketua tidak terkait bertindak sebagai pengganti dengan alasan
     * wajib. Pengajuan oleh Ketua atau atas akun Ketua diputuskan anggota lain tanpa alasan pengganti (P3).
     */
    public function needsSubstituteReason(User $decider): bool
    {
        $isAboutChair = $this->subject instanceof User && $this->subject->isOversightChair();

        return ! $decider->isOversightChair() && ! $this->requester->isOversightChair() && ! $isAboutChair;
    }

    /**
     * Uraian singkat untuk antrean, notifikasi, dan peringatan. Perubahan peran menyebut peran barunya. Dengan
     * $hidesFileName nama berkas diganti "berkas Rahasia", untuk penerima notifikasi yang tidak boleh melihatnya.
     */
    public function summary(bool $hidesFileName = false): string
    {
        $roleChange = $this->type === ApprovalType::PerubahanPeran ? ": {$this->newRolesLabel()}" : '';

        return match (true) {
            $this->subject instanceof User => "{$this->type->label()} untuk {$this->subject->name} ({$this->subject->email}){$roleChange}",
            $this->subject instanceof Assignment => "{$this->type->label()} {$this->subject->code}",
            $this->subject instanceof File => "{$this->type->label()}: ".($hidesFileName ? 'berkas Rahasia' : $this->subject->original_name),
            $this->type === ApprovalType::PenerimaHashLog => "{$this->type->label()} menjadi ".implode(', ', $this->payload['emails']),
            $this->type === ApprovalType::UbahPengaturan => "{$this->type->label()}: ".SettingType::from($this->payload['setting'])->label(),
            default => $this->type->label(),
        };
    }

    /**
     * Isi lengkap yang diputuskan di H-09 bila ringkasan tidak cukup, misalnya teks kerahasiaan baru.
     */
    public function details(): ?string
    {
        return $this->type === ApprovalType::UbahPengaturan ? app(SettingChanges::class)->details($this->payload) : null;
    }

    /**
     * Peran baru yang diajukan dengan nama peran, misalnya "Kepala SPI + Auditor SPI", "Dewan Pengawas (Ketua)", atau
     * "PIC Unit, unit SMP YPVDP".
     */
    public function newRolesLabel(): ?string
    {
        if ($this->type !== ApprovalType::PerubahanPeran) {
            return null;
        }

        $roleNames = Role::query()->whereIn('slug', $this->payload['roles'])->get()->mapWithKeys(fn (Role $role): array => [$role->slug->value => $role->name]);
        $label = collect($this->payload['roles'])->map(fn (string $slug): string => $roleNames[$slug] ?? $slug)->implode(' + ');
        $unit = isset($this->payload['unit_id']) ? Unit::query()->find($this->payload['unit_id'])?->name : null;

        return $label.($this->payload['is_chair'] ? ' (Ketua)' : '').($unit === null ? '' : ", unit {$unit}");
    }
}
