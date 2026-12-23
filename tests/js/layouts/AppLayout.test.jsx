import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import AppLayout from '../../../resources/js/layouts/AppLayout';

let page;

vi.mock('@inertiajs/react', () => ({ usePage: () => page }));
vi.mock('../../../resources/js/components/BilahAtas', () => ({ default: () => <header>Bilah atas</header> }));

const layoutWith = (flash) => {
    page = { flash };

    return <AppLayout>Isi halaman</AppLayout>;
};

describe('AppLayout', () => {
    afterEach(cleanup);

    it('pesan sukses dan peringatan ada di satu wadah status yang menempel di atas, di bawah lapisan menu', () => {
        render(layoutWith({ success: 'Bidang disimpan.', warning: 'Email belum terkirim.' }));

        const status = screen.getByRole('status');
        expect(within(status).getByText('Bidang disimpan.')).toBeTruthy();
        expect(within(status).getByText('Email belum terkirim.')).toBeTruthy();
        expect([...status.classList]).toEqual(expect.arrayContaining(['sticky', 'top-0', 'z-20']));
    });

    it('wadah status tetap ada dan kosong saat tidak ada pesan', () => {
        const { rerender } = render(layoutWith(undefined));
        const status = screen.getByRole('status');

        expect(status.childElementCount).toBe(0);

        rerender(layoutWith({ success: 'Bidang disimpan.' }));

        expect(screen.getByRole('status')).toBe(status);
        expect(status.textContent).toBe('Bidang disimpan.');
    });

    it('pesan yang ditutup tidak muncul lagi, tetapi pesan berikutnya dengan isi yang sama tetap tampil', () => {
        const { rerender } = render(layoutWith({ success: 'Bidang disimpan.' }));

        fireEvent.click(screen.getByRole('button', { name: 'Tutup pesan' }));

        expect(screen.queryByText('Bidang disimpan.')).toBeNull();

        rerender(layoutWith({ success: 'Bidang disimpan.' }));

        expect(screen.getByText('Bidang disimpan.')).toBeTruthy();
    });
});
