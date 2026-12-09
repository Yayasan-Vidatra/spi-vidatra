<?php

namespace App\Models;

use App\Enums\EscalationType;
use App\Enums\FollowUpType;
use Database\Factories\FollowUpFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Tindak lanjut bertenggat Piagam di satu penugasan (F-21). Dicatat, diubah tanggalnya (alasan wajib), dan ditandai
 * selesai hanya oleh Kepala SPI, juga setelah penugasan ditutup. Semua kolom diisi eksplisit oleh aplikasi.
 */
class FollowUp extends Model
{
    /** @use HasFactory<FollowUpFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FollowUpType::class,
            'delivered_on' => 'date',
            'due_on' => 'date',
            'completed_on' => 'date',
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
     * @return MorphOne<Escalation, $this>
     */
    public function escalation(): MorphOne
    {
        return $this->morphOne(Escalation::class, 'subject')->where('type', EscalationType::TindakLanjut);
    }

    public function isCompleted(): bool
    {
        return $this->completed_on !== null;
    }

    /**
     * "Tindak lanjut temuan berisiko tinggi: Kas kecil", atau label jenisnya saja.
     */
    public function label(): string
    {
        return $this->type->label().($this->title === null ? '' : ": {$this->title}");
    }
}
