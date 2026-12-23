<?php

namespace App\Http\Requests;

use App\Models\DocumentRequest;
use App\Models\RequestItem;
use App\Models\Unit;
use App\Models\UnitDivision;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Unit, bidang, dan daftar dokumen satu permintaan (US-38), juga untuk tambahannya (US-46). Setiap dokumen berlaku untuk
 * semua unit yang dikirim. Dokumen menyebut nama bidang; di tiap unit nama itu dicocokkan ke bidang yang dipilih, atau ke
 * padanan yang dipilih pembuat bila unit itu tidak punya bidang bernama sama.
 */
abstract class RequestBatchContentRequest extends FormRequest
{
    public const int MaxItems = 30;

    /**
     * @var list<array{unit_id: int, division_ids: list<int>, items: list<array{name: string, description: string|null, formats: list<string>, unit_division_id: int}>}>
     */
    private array $units = [];

    /**
     * Ruang unit yang sudah ada di permintaan ini, per unit_id; kosong untuk permintaan baru.
     *
     * @return Collection<int, DocumentRequest>
     */
    abstract protected function existingRooms(): Collection;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function contentRules(): array
    {
        return [
            'units' => ['required', 'array', 'list'],
            'units.*' => ['required', 'array:unit_id,division_ids,mappings'],
            'units.*.unit_id' => ['required', 'integer', 'distinct', Rule::exists('units', 'id')],
            'units.*.division_ids' => ['present', 'array', 'list'],
            'units.*.division_ids.*' => ['required', 'integer', 'distinct'],
            'units.*.mappings' => ['sometimes', 'array', 'list'],
            'units.*.mappings.*' => ['required', 'array:division,unit_division_id'],
            'units.*.mappings.*.division' => ['required', 'string'],
            'units.*.mappings.*.unit_division_id' => ['required', 'integer'],
            'items' => ['present', 'array', 'list', 'max:'.self::MaxItems],
            'items.*' => ['required', 'array:name,description,formats,division'],
            // Nama dokumen menjadi nama berkas, jadi karakter yang tidak boleh ada di nama berkas ditolak.
            'items.*.name' => ['required', 'string', 'max:150', 'not_regex:/[\\/\\\\:*?"<>|\x00-\x1F\x7F]/u'],
            'items.*.description' => ['nullable', 'string', 'max:1000'],
            'items.*.formats' => ['required', 'array', 'list', 'min:1'],
            // Tanpa distinct: aturan itu membandingkan format antardokumen, bukan di satu dokumen.
            'items.*.formats.*' => ['required', 'string', Rule::in(array_keys(RequestItem::formatGroups()))],
            'items.*.division' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'units.required' => 'Pilih minimal satu unit.',
            'units.array' => 'Daftar unit tidak valid.',
            'units.list' => 'Daftar unit tidak valid.',
            'units.*.unit_id.exists' => 'Unit tidak ditemukan.',
            'units.*.unit_id.distinct' => 'Unit yang sama dikirim lebih dari sekali.',
            'units.*.mappings.*.unit_division_id.required' => 'Pilih padanan bidangnya.',
            'items.array' => 'Daftar dokumen tidak valid.',
            'items.list' => 'Daftar dokumen tidak valid.',
            'items.max' => 'Satu permintaan paling banyak berisi '.self::MaxItems.' dokumen.',
            'items.*.required' => 'Isian dokumen ke-:position tidak valid.',
            'items.*.array' => 'Isian dokumen ke-:position tidak valid.',
            'items.*.name.required' => 'Nama dokumen ke-:position wajib diisi.',
            'items.*.name.string' => 'Nama dokumen ke-:position tidak valid.',
            'items.*.name.max' => 'Nama dokumen ke-:position maksimal 150 karakter.',
            'items.*.name.not_regex' => 'Nama dokumen ke-:position tidak boleh memuat karakter / \\ : * ? " < > |.',
            'items.*.description.string' => 'Keterangan dokumen ke-:position tidak valid.',
            'items.*.description.max' => 'Keterangan dokumen ke-:position maksimal 1000 karakter.',
            'items.*.formats.required' => 'Pilih minimal satu format untuk dokumen ke-:position.',
            'items.*.formats.array' => 'Format dokumen ke-:position tidak valid.',
            'items.*.formats.list' => 'Format dokumen ke-:position tidak valid.',
            'items.*.formats.min' => 'Pilih minimal satu format untuk dokumen ke-:position.',
            'items.*.formats.*.in' => 'Format dokumen tidak dikenali.',
            'items.*.division.required' => 'Pilih bidang untuk dokumen ke-:position.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty()) {
                    $this->resolveUnits($validator);
                }
            },
        ];
    }

    /**
     * Isian per unit setelah nama bidang dicocokkan ke bidang unitnya.
     *
     * @return list<array{unit_id: int, division_ids: list<int>, items: list<array{name: string, description: string|null, formats: list<string>, unit_division_id: int}>}>
     */
    public function units(): array
    {
        return $this->units;
    }

    private function resolveUnits(Validator $validator): void
    {
        $rooms = $this->existingRooms();
        $units = Unit::query()->with('divisions')->findMany($this->collect('units')->pluck('unit_id'))->keyBy('id');

        foreach ($this->input('units') as $index => $input) {
            $unit = $units->get((int) $input['unit_id']);
            $room = $rooms->get($unit->id);
            $chosenIds = array_map(intval(...), $input['division_ids']);
            $chosen = $unit->divisions->whereIn('id', $chosenIds);

            // Bidang nonaktif tidak bisa dipilih untuk permintaan baru; yang sudah ada di ruangnya tetap bisa mendapat dokumen.
            if ($chosen->count() !== count($chosenIds) || $chosen->contains('is_active', false)) {
                $validator->errors()->add("units.{$index}.division_ids", "Ada bidang {$unit->name} yang tidak tersedia. Muat ulang halaman.");

                continue;
            }

            $available = $room === null ? $chosen : $chosen->concat($room->divisions)->unique('id');

            if ($available->isEmpty()) {
                $validator->errors()->add("units.{$index}.division_ids", "Pilih minimal satu bidang di {$unit->name}.");

                continue;
            }

            if ($room !== null && $this->input('items') === [] && $chosen->pluck('id')->diff($room->divisions->modelKeys())->isEmpty()) {
                $validator->errors()->add("units.{$index}.division_ids", "Belum ada bidang atau dokumen baru untuk {$unit->name}.");

                continue;
            }

            $this->units[] = [
                'unit_id' => $unit->id,
                'division_ids' => $chosenIds,
                'items' => $this->resolveItems($validator, $index, $unit, $available, collect($input['mappings'] ?? []), $room),
            ];
        }
    }

    /**
     * @param  Collection<int, UnitDivision>  $available
     * @param  Collection<int, array{division: string, unit_division_id: int|string}>  $mappings
     * @return list<array{name: string, description: string|null, formats: list<string>, unit_division_id: int}>
     */
    private function resolveItems(Validator $validator, int $unitIndex, Unit $unit, Collection $available, Collection $mappings, ?DocumentRequest $room): array
    {
        $key = fn (string $value): string => mb_strtolower(trim($value));
        $takenNames = $room === null ? [] : $room->requestedItems->mapWithKeys(fn (RequestItem $item): array => ["{$item->unit_division_id}:{$key($item->name)}" => true])->all();
        $items = [];

        foreach ($this->input('items') as $index => $item) {
            $mappedId = (int) ($mappings->first(fn (array $mapping): bool => $key($mapping['division']) === $key($item['division']))['unit_division_id'] ?? 0);
            $division = $available->first(fn (UnitDivision $division): bool => $key($division->name) === $key($item['division']))
                ?? $available->firstWhere('id', $mappedId);

            if ($division === null) {
                $validator->errors()->add("units.{$unitIndex}.mappings", "Pilih bidang di {$unit->name} untuk dokumen bidang {$item['division']}.");

                continue;
            }

            $nameKey = "{$division->id}:{$key($item['name'])}";

            if (isset($takenNames[$nameKey])) {
                $validator->errors()->add("items.{$index}.name", "Dokumen \"{$item['name']}\" sudah ada di bidang {$division->name} {$unit->name}.");

                continue;
            }

            $takenNames[$nameKey] = true;
            $items[] = [
                'name' => trim($item['name']),
                'description' => $item['description'] ?? null,
                'formats' => $item['formats'],
                'unit_division_id' => $division->id,
            ];
        }

        return $items;
    }
}
