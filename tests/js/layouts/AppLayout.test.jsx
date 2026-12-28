import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import AppLayout from '../../../resources/js/layouts/AppLayout';

let page;

vi.mock('@inertiajs/react', () => ({ usePage: () => page }));
vi.mock('../../../resources/js/components/BilahAtas', () => ({ default: () => <header>Bilah atas</header>, NavigasiBawah: () => null }));
vi.mock('../../../resources/js/components/BilahSamping', () => ({ default: () => <aside>Menu samping</aside> }));
vi.mock('../../../resources/js/components/MenuBaru', () => ({ default: () => <button type="button">Baru</button> }));

const layoutWith = (flash) => {
    page = { flash };

    return <AppLayout>Isi halaman</AppLayout>;
};

describe('AppLayout', () => {
    afterEach(cleanup);

    it('pesan sukses dan peringatan ada di satu wadah status yang menempel di bawah bilah atas, di bawah lapisan menu', () => {
        render(layoutWith({ success: 'Bidang disimpan.', warning: 'Email belum terkirim.' }));

        const status = screen.getByRole('status');
        expect(within(status).getByText('Bidang disimpan.')).toBeTruthy();
        expect(within(status).getByText('Email belum terkirim.')).toBeTruthy();
        expect([...status.classList]).toEqual(expect.arrayContaining(['sticky', 'top-bilah', 'z-20']));
    });

    it('wadah status tetap ada dan kosong saat tidak ada pesan', () => {
        const { rerender } = render(layoutWith(undefined));
        const status = screen.getByRole('status');

        expect(status.childElementCount).toBe(0);

        rerender(layoutWith({ success: 'Bidang disimpan.' }));

        expect(screen.getByRole('status')).toBe(status);
        expect(status.textContent).toBe('Bidang disimpan.');
    });

    it('tombol Baru yang melayang hanya di halaman utama dan halaman yang punya tindakan, bukan di atas formulir', () => {
        const at = (url, props) => {
            page = { url, props: { auth: { user: { name: 'Rina' } } } };

            return <AppLayout {...props}>Isi halaman</AppLayout>;
        };
        const { rerender } = render(at('/dasbor#notifikasi'));
        expect(screen.getByRole('button', { name: 'Baru' })).toBeTruthy();
        expect(screen.getByText('Menu samping')).toBeTruthy();

        rerender(at('/permintaan-dokumen/buat'));
        expect(screen.queryByRole('button', { name: 'Baru' })).toBeNull();

        rerender(at('/penugasan/7?folder=2', { newActions: [false, { label: 'Unggah berkas' }] }));
        expect(screen.getByRole('button', { name: 'Baru' })).toBeTruthy();
    });

    it('pesan yang ditutup tidak muncul lagi, tetapi pesan berikutnya dengan isi yang sama tetap tampil', () => {
        const { rerender } = render(layoutWith({ success: 'Bidang disimpan.' }));

        fireEvent.click(screen.getByRole('button', { name: 'Tutup pesan' }));

        expect(screen.queryByText('Bidang disimpan.')).toBeNull();

        rerender(layoutWith({ success: 'Bidang disimpan.' }));

        expect(screen.getByText('Bidang disimpan.')).toBeTruthy();
    });
});
