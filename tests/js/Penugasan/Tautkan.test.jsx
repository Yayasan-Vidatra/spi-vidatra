import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import Tautkan from '../../../resources/js/pages/Penugasan/Tautkan';

const { get, post } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, preserveScroll, preserveState, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { get },
    useForm: (initial) => {
        const [data, setAll] = useState(initial);

        return { data, setData: (key, value) => setAll((current) => ({ ...current, [key]: value })), post: (url) => post(url, data), processing: false, errors: {} };
    },
}));
vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <main>{children}</main> }));

const item = (id, name, extra = {}) => ({ id, name, unit: 'SMP YPVDP', division: 'Bendahara', request: 'Dokumen kas', version_number: 1, accepted_at: '2027-02-01T01:00:00+00:00', is_linked: false, ...extra });

const page = (props = {}) => (
    <Tautkan
        assignment={{ id: 7, code: '2027-01-SMP-KAS' }}
        folder={{ id: 2, name: '03 Kertas Kerja' }}
        items={{ data: [item(1, 'Laporan kas'), item(2, 'Rekap gaji', { unit: 'SD YPVDP' }), item(3, 'SK', { is_linked: true })], last_page: 1 }}
        units={[{ id: 1, name: 'SD YPVDP' }]}
        filters={{ q: null, unit: null }}
        maxItems={100}
        {...props}
    />
);

beforeEach(() => {
    get.mockClear();
    post.mockClear();
});
afterEach(cleanup);

describe('Ambil dokumen unit', () => {
    it('mengirim beberapa dokumen sekaligus, dan yang sudah ditautkan tidak bisa dipilih', () => {
        render(page());
        const submit = screen.getByRole('button', { name: 'Tambahkan' });
        expect(submit.disabled).toBe(true);
        expect(screen.getByRole('checkbox', { name: /SK/ }).disabled).toBe(true);

        fireEvent.click(screen.getByRole('checkbox', { name: /Laporan kas/ }));
        fireEvent.click(screen.getByRole('checkbox', { name: /Rekap gaji/ }));
        fireEvent.click(screen.getByRole('button', { name: 'Tambahkan 2 dokumen' }));

        expect(post).toHaveBeenCalledWith('/penugasan/7/folder/2/tautan', { items: [1, 2] });
    });

    it('mempertahankan pilihan saat saringan mengganti isi daftar', () => {
        const { rerender } = render(page());
        fireEvent.click(screen.getByRole('checkbox', { name: /Laporan kas/ }));

        fireEvent.change(screen.getByLabelText('Unit'), { target: { value: '1' } });
        expect(get).toHaveBeenCalledWith('/penugasan/7/folder/2/tautkan', { unit: '1' }, { preserveState: true, preserveScroll: true });
        rerender(page({ items: { data: [item(2, 'Rekap gaji')], last_page: 1 }, filters: { q: null, unit: 1 } }));

        expect(screen.getByText('1 dipilih untuk 03 Kertas Kerja')).toBeTruthy();
    });

    it('mengarahkan ke Permintaan Dokumen saat belum ada dokumen Diterima', () => {
        render(page({ items: { data: [], last_page: 1 } }));

        expect(screen.getByText(/Belum ada dokumen unit yang Diterima/)).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Buka Permintaan Dokumen' })).toBeTruthy();
    });
});
