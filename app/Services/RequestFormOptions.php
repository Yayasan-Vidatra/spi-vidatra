<?php

namespace App\Services;

use App\Http\Requests\RequestBatchContentRequest;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\UnitDivision;

/**
 * Pilihan unit, bidang aktif, dan format dokumen untuk formulir H-16 dan tambahan isi permintaan (US-38, US-46).
 */
class RequestFormOptions
{
    /**
     * @return array{units: list<array<string, mixed>>, formatGroups: list<array{key: string, label: string, extensions: list<string>}>, maxItems: int}
     */
    public function all(): array
    {
        return [
            'units' => Unit::query()
                ->withCount('picUsers')
                ->with(['divisions' => fn ($divisions) => $divisions->where('is_active', true)->orderByDesc('is_head')->orderBy('id')])
                ->orderBy('id')
                ->get()
                ->map(fn (Unit $unit): array => [
                    'id' => $unit->id,
                    'code' => $unit->code,
                    'name' => $unit->name,
                    'pic_count' => $unit->pic_users_count,
                    'divisions' => $unit->divisions->map(fn (UnitDivision $division): array => $division->only(['id', 'name']))->all(),
                ])
                ->all(),
            'formatGroups' => collect(RequestItem::formatGroups())
                ->map(fn (array $group, string $key): array => [
                    'key' => $key,
                    'label' => $group['label'],
                    'extensions' => $group['extensions'],
                ])
                ->values()
                ->all(),
            'maxItems' => RequestBatchContentRequest::MaxItems,
        ];
    }
}
