import { describe, expect, it } from 'vitest';
import { availableDivisions, divisionNames, emptyItem, initialContent, toPayload, unmatchedDivisions } from '../../../resources/js/components/requestContent';

const smp = {
    id: 2,
    divisions: [
        { id: 20, name: 'Kepala Sekolah' },
        { id: 21, name: 'Bendahara' },
    ],
};
const ph = {
    id: 4,
    divisions: [
        { id: 40, name: 'Ketua Harian' },
        { id: 41, name: 'Keuangan' },
    ],
};
const units = [smp, ph];

describe('isian permintaan dokumen', () => {
    it('mencentang semua bidang aktif untuk unit yang dipilih', () => {
        const content = initialContent(units, { selectedUnitIds: [2] });

        expect(content.unitIds).toEqual([2]);
        expect(content.divisionIds).toEqual({ 2: [20, 21], 4: [40, 41] });
    });

    it('meminta padanan hanya di unit yang tidak punya bidang bernama sama', () => {
        const content = { ...initialContent(units, { selectedUnitIds: [2, 4] }), items: [{ ...emptyItem(0), name: 'Kas', formats: ['pdf'], division: 'bendahara' }] };

        expect(unmatchedDivisions(content, smp)).toEqual([]);
        expect(unmatchedDivisions(content, ph)).toEqual(['bendahara']);
    });

    it('mengirim unit terpilih saja, dengan padanan yang masih diperlukan', () => {
        const content = {
            ...initialContent(units, { selectedUnitIds: [4] }),
            mappings: { 4: { Bendahara: '41', 'Ketua Harian': '40' } },
            items: [{ ...emptyItem(3), name: 'Kas', formats: ['pdf'], division: 'Bendahara' }],
        };

        expect(toPayload(content, units)).toEqual({
            units: [{ unit_id: 4, division_ids: [40, 41], mappings: [{ division: 'Bendahara', unit_division_id: 41 }] }],
            items: [{ name: 'Kas', description: '', formats: ['pdf'], division: 'Bendahara' }],
        });
    });

    it('unit yang sudah punya ruang tidak mendapat bidang baru sendiri, tetapi bidang lamanya bisa menerima dokumen', () => {
        const rooms = { 2: [{ id: 21, name: 'Bendahara' }] };
        const content = initialContent(units, { selectedUnitIds: [2], rooms });

        expect(content.divisionIds[2]).toEqual([]);
        expect(availableDivisions(content, smp, rooms).map((division) => division.id)).toEqual([21]);
        expect(divisionNames(content, units, rooms)).toEqual(['Bendahara']);
    });
});
