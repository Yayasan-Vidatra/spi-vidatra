import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Index from '../../../resources/js/pages/BidangPic/Index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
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

        expect(within(rowOf('Kepala Sekolah')).queryByRole('button', { name: 'Nonaktifkan' })).toBeNull();
        expect(within(rowOf('Kepala Sekolah')).queryByRole('button', { name: 'Hapus' })).toBeNull();
        expect(within(rowOf('Sarpras')).queryByRole('button', { name: 'Hapus' })).toBeNull();
    });

    it('konfirmasi menonaktifkan menyebut jumlah pemegang', () => {
        render(<Index units={[unitWith()]} />);

        fireEvent.click(within(rowOf('Sarpras')).getByRole('button', { name: 'Nonaktifkan' }));

        expect(screen.getByText(/masih punya 1 pemegang: Rina/)).toBeTruthy();
        expect(screen.getByText('Ya, nonaktifkan').closest('form').dataset.action).toBe('patch /bidang-pic/11');
    });

    it('pilihan pemegang hanya PIC unit yang belum memegang bidang itu', () => {
        render(<Index units={[unitWith()]} />);

        fireEvent.click(within(rowOf('Sarpras')).getByRole('button', { name: 'Tambah pemegang' }));

        expect(screen.getAllByRole('option', { hidden: true }).map((option) => option.textContent)).toEqual(['Pilih PIC', 'Budi (budi@vidatra.sch.id)']);
    });
});
