/**
 * Isian unit, bidang, dan dokumen di formulir permintaan (H-16 dan tambahan isi). `rooms` memuat bidang yang sudah ada per
 * unit pada permintaan yang berjalan; kosong untuk permintaan baru.
 */
const sameName = (left, right) => left.trim().toLowerCase() === right.trim().toLowerCase();

export function initialContent(units, { selectedUnitIds = [], rooms = {}, withItem = false } = {}) {
    return {
        unitIds: units.filter((unit) => selectedUnitIds.includes(unit.id)).map((unit) => unit.id),
        // Bawaan: semua bidang aktif tercentang. Unit yang sudah punya ruang hanya mendapat bidang yang dipilih.
        divisionIds: Object.fromEntries(units.map((unit) => [unit.id, rooms[unit.id] ? [] : unit.divisions.map((division) => division.id)])),
        mappings: {},
        items: withItem ? [emptyItem(0)] : [],
    };
}

export function emptyItem(key) {
    return { key, name: '', description: '', formats: [], division: '' };
}

/**
 * Bidang yang bisa menerima dokumen di satu unit: yang sudah ada di ruangnya dan yang dicentang.
 */
export function availableDivisions(content, unit, rooms = {}) {
    const existing = rooms[unit.id] ?? [];
    const chosen = unit.divisions.filter((division) => content.divisionIds[unit.id].includes(division.id));

    return [...existing, ...chosen.filter((division) => !existing.some((other) => other.id === division.id))];
}

/**
 * Nama bidang yang bisa dipilih untuk dokumen, dari semua unit yang dipilih, tanpa nama ganda.
 */
export function divisionNames(content, units, rooms = {}) {
    const names = [];

    for (const unit of units.filter((entry) => content.unitIds.includes(entry.id))) {
        for (const division of availableDivisions(content, unit, rooms)) {
            if (!names.some((name) => sameName(name, division.name))) {
                names.push(division.name);
            }
        }
    }

    return names;
}

/**
 * Bidang dokumen yang namanya tidak ada di unit ini, sehingga pembuat harus memilih padanannya.
 */
export function unmatchedDivisions(content, unit, rooms = {}) {
    const available = availableDivisions(content, unit, rooms);
    const names = [...new Set(content.items.map((item) => item.division).filter(Boolean))];

    return names.filter((name) => !available.some((division) => sameName(division.name, name)));
}

export function toPayload(content, units, rooms = {}) {
    return {
        units: units
            .filter((unit) => content.unitIds.includes(unit.id))
            .map((unit) => ({
                unit_id: unit.id,
                division_ids: content.divisionIds[unit.id],
                mappings: unmatchedDivisions(content, unit, rooms)
                    .filter((name) => content.mappings[unit.id]?.[name])
                    .map((name) => ({ division: name, unit_division_id: Number(content.mappings[unit.id][name]) })),
            })),
        items: content.items.map(({ name, description, formats, division }) => ({ name, description, formats, division })),
    };
}

/**
 * Isi permintaan dalam satu baris, misalnya "2 unit, 3 dokumen".
 */
export function contentSummary(content) {
    if (content.unitIds.length === 0) {
        return 'Belum ada unit yang dipilih';
    }

    return `${content.unitIds.length} unit, ${content.items.length > 0 ? `${content.items.length} dokumen` : 'tanpa daftar dokumen'}`;
}
