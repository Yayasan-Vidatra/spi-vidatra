<?php

namespace App\Http\Requests;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filter H-11 (US-26): pengguna, aksi, jenis objek, dan rentang tanggal (WITA). Dipakai untuk daftar dan ekspor CSV.
 */
class AuditLogFilterRequest extends FormRequest
{
    /**
     * Jenis objek yang bisa dipilih, dengan label untuk tampilan dan ekspor.
     *
     * @var array<string, string>
     */
    public const array SubjectTypes = [
        'penugasan' => 'Penugasan',
        'folder' => 'Folder',
        'berkas' => 'Berkas',
        'permintaan' => 'Permintaan dokumen',
        'App\\Models\\DocumentRequest' => 'Ruang unit permintaan',
        'App\\Models\\RequestItem' => 'Dokumen permintaan',
        'berbagi' => 'Berbagi',
        'pengajuan' => 'Pengajuan',
        'pengguna' => 'Pengguna',
        'unit' => 'Unit',
        'bidang' => 'Bidang PIC',
        'hari-libur' => 'Hari libur',
        'tindak-lanjut' => 'Tindak lanjut',
    ];

    public function authorize(): bool
    {
        return $this->user()->can('viewAny', AuditLog::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer'],
            'action' => ['nullable', Rule::enum(AuditAction::class)],
            'subject_type' => ['nullable', Rule::in(array_keys(self::SubjectTypes))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.date_format' => 'Tanggal awal tidak valid.',
            'to.date_format' => 'Tanggal akhir tidak valid.',
            'to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
        ];
    }

    /**
     * Log yang boleh dilihat pengguna, disaring sesuai isian, terbaru dulu.
     *
     * @return Builder<AuditLog>
     */
    public function logs(): Builder
    {
        $timezone = config('app.business_timezone');
        $filters = $this->validated();

        return AuditLog::query()
            ->visibleTo($this->user())
            ->when($filters['user_id'] ?? null, fn (Builder $query, int $userId) => $query->where('user_id', $userId))
            ->when($filters['action'] ?? null, fn (Builder $query, string $action) => $query->where('action', $action))
            ->when($filters['subject_type'] ?? null, fn (Builder $query, string $type) => $query->where('subject_type', $type))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('occurred_at', '>=', now($timezone)->setDateFrom($from)->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('occurred_at', '<=', now($timezone)->setDateFrom($to)->endOfDay()->utc()))
            ->orderByDesc('id');
    }

    /**
     * @return array<string, string|null>
     */
    public function filters(): array
    {
        return array_merge(['user_id' => null, 'action' => null, 'subject_type' => null, 'from' => null, 'to' => null], $this->validated());
    }

    /**
     * Pengguna yang muncul di log yang boleh dilihat, untuk pilihan filter.
     *
     * @return list<array{id: int, name: string}>
     */
    public function userOptions(): array
    {
        return User::query()
            ->whereIn('id', AuditLog::query()->visibleTo($this->user())->whereNotNull('user_id')->select('user_id')->distinct())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map->only(['id', 'name'])
            ->values()
            ->all();
    }
}
