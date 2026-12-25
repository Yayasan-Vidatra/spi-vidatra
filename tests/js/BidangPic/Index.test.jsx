import { router } from '@inertiajs/react';
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Index from '../../../resources/js/pages/BidangPic/Index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { patch: vi.fn() },
    Link: ({ children, href }) => <a href={href}>{children}</a>,
    Form: ({ children, action, method }) => <form data-action={`${method} ${action}`}>{typeof children === 'function' ? children({ errors: {}, processing: false }) : children}</form>,
}));
vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <main>{children}</main> }));

const rina = { id: 7, name: 'Rina', email: 'rina@vidatra.sch.id', has_active_division: true };
const budi = { id: 8, name: 'Budi', email: 'budi@vidatra.sch.id', has_active_division: false };

function unitWith(attributes = {}) {
    return {
        id: 1,
        name: 'SMP YPVDP',
        has_head: false,
        pics: [rina, budi],
        divisions: [
            { id: 10, name: 'Kepala Sekolah', is_head: true, is_active: true, holders: [] },
            { id: 11, name: 'Sarpras', is_head: false, is_active: true, holders: [rina] },
        ],
        ...attributes,
    };
}

const openMenu = (name) => fireEvent.click(screen.getByRole('button', { name: `Tindakan untuk ${name}` }));
const rowOf = (name) => screen.getByRole('heading', { name }).closest('li');

describe('Bidang PIC', () => {
    afterEach(cleanup);

    it('memperingatkan unit tanpa kepala unit dan PIC tanpa bidang', () => {
        render(<Index units={[unitWith()]} />);

        expect(screen.getByText(/Belum ada kepala unit/)).toBeTruthy();
        expect(screen.getByText(/PIC tanpa bidang aktif: Budi\./)).toBeTruthy();
    });

    it('bidang kepala unit tidak punya tombol Nonaktifkan dan Hapus, bidang berpemegang tidak punya tombol Hapus', () => {
        render(<Index units={[unitWith()]} />);

        openMenu('Kepala Sekolah');
        expect(within(rowOf('Kepala Sekolah')).getByRole('button', { name: 'Ganti nama Kepala Sekolah' })).toBeTruthy();
        expect(within(rowOf('Kepala Sekolah')).queryByRole('button', { name: /Nonaktifkan|Hapus/ })).toBeNull();
        openMenu('Sarpras');
        expect(within(rowOf('Sarpras')).getByRole('button', { name: 'Nonaktifkan Sarpras' })).toBeTruthy();
        expect(within(rowOf('Sarpras')).queryByRole('button', { name: /Hapus/ })).toBeNull();
    });

    it('bidang nonaktif bisa diaktifkan lagi dari menunya', () => {
        render(<Index units={[unitWith({ divisions: [{ id: 11, name: 'Sarpras', is_head: false, is_active: false, holders: [] }] })]} />);

        openMenu('Sarpras');
        fireEvent.click(screen.getByRole('button', { name: 'Aktifkan Sarpras' }));

        expect(router.patch.mock.calls[0].slice(0, 2)).toEqual(['/bidang-pic/11', { is_active: true }]);
    });

    it('konfirmasi menonaktifkan menyebut jumlah pemegang', () => {
        render(<Index units={[unitWith()]} />);

        openMenu('Sarpras');
        fireEvent.click(screen.getByRole('button', { name: 'Nonaktifkan Sarpras' }));

        expect(screen.getByText(/masih punya 1 pemegang: Rina/)).toBeTruthy();
        expect(screen.getByText('Ya, nonaktifkan').closest('form').dataset.action).toBe('patch /bidang-pic/11');
    });

    it('pilihan pemegang hanya PIC unit yang belum memegang bidang itu', () => {
        render(<Index units={[unitWith()]} />);

        fireEvent.click(within(rowOf('Sarpras')).getByRole('button', { name: 'Tambah pemegang Sarpras' }));

        expect(screen.getAllByRole('option', { hidden: true }).map((option) => option.textContent)).toEqual(['Pilih PIC', 'Budi (budi@vidatra.sch.id)']);
    });

    const unitWithHolders = (headHolders, sarprasHolders, sarprasIsActive = true) =>
        unitWith({
            has_head: headHolders.length > 0,
            divisions: [
                { id: 10, name: 'Kepala Sekolah', is_head: true, is_active: true, holders: headHolders },
                { id: 11, name: 'Sarpras', is_head: false, is_active: sarprasIsActive, holders: sarprasHolders },
            ],
        });
    const openRelease = (unit, holder, division) => {
        render(<Index units={[unit]} />);
        fireEvent.click(screen.getByRole('button', { name: `Lepas ${holder} dari ${division}` }));
    };
    const noHeadWarning = 'SMP YPVDP tidak akan punya kepala unit.';
    const noDivisionWarning = 'Rina tidak akan punya bidang aktif.';

    it('Lepas meminta konfirmasi dulu, menyebut nama PIC, bidang, dan unitnya', () => {
        openRelease(unitWithHolders([rina, budi], [rina]), 'Rina', 'Sarpras');

        expect(screen.getByText('Rina tidak lagi memegang bidang Sarpras di SMP YPVDP.')).toBeTruthy();
        expect(screen.getByText('Ya, lepas').closest('form').dataset.action).toBe('delete /bidang-pic/11/pemegang/7');
        expect(screen.queryByText(noHeadWarning)).toBeNull();
        expect(screen.queryByText(noDivisionWarning)).toBeNull();
    });

    it('memilih Batal menutup konfirmasi tanpa melepas', () => {
        openRelease(unitWithHolders([rina], [rina]), 'Rina', 'Sarpras');

        fireEvent.click(screen.getByText('Batal'));

        expect(screen.queryByText('Ya, lepas')).toBeNull();
        expect(within(rowOf('Sarpras')).getByText('Rina')).toBeTruthy();
    });

    it('memperingatkan bila satu-satunya kepala unit dilepas', () => {
        openRelease(unitWithHolders([rina], [rina]), 'Rina', 'Kepala Sekolah');

        expect(screen.getByText(noHeadWarning)).toBeTruthy();
        expect(screen.queryByText(noDivisionWarning)).toBeNull();
    });

    it('memperingatkan bila satu-satunya bidang aktif PIC dilepas; bidang nonaktif tidak dihitung', () => {
        openRelease(unitWithHolders([rina, budi], [rina], false), 'Rina', 'Kepala Sekolah');

        expect(screen.getByText(noDivisionWarning)).toBeTruthy();
        expect(screen.queryByText(noHeadWarning)).toBeNull();
    });

    it('menampilkan kedua peringatan bila keduanya berlaku', () => {
        openRelease(unitWithHolders([rina], []), 'Rina', 'Kepala Sekolah');

        expect(screen.getByText(noHeadWarning)).toBeTruthy();
        expect(screen.getByText(noDivisionWarning)).toBeTruthy();
    });
});
