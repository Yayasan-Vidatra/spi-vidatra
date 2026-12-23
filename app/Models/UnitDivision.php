<?php

namespace App\Models;

use Database\Factories\UnitDivisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Bidang di satu unit, misalnya Sarpras di SMP (US-35, US-36). `is_head` menandai bidang kepala unit. Bidang nonaktif
 * tidak bisa dipilih lagi, tetapi pemegangnya tetap tersimpan. Pemegang diubah lewat DivisionHolders agar tercatat.
 */
#[Fillable(['name', 'is_head', 'is_active'])]
class UnitDivision extends Model
{
    /** @use HasFactory<UnitDivisionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_head' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * PIC pemegang bidang ini.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }
}
