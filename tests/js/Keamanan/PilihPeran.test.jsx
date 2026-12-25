import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import PilihPeran from '../../../resources/js/pages/Keamanan/PilihPeran';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, className }) => (
        <a href={href} className={className}>
            {children}
        </a>
    ),
    router: { post },
    usePage: () => ({ props: { auth: { isSignedIn: true } } }),
}));

const roles = (active) => [
    { slug: 'kepala-spi', name: 'Kepala SPI', is_active: active === 'kepala-spi' },
    { slug: 'auditor-spi', name: 'Auditor SPI', is_active: active === 'auditor-spi' },
];

describe('Pilih Peran', () => {
    beforeEach(() => {
        post.mockReset();
    });
    afterEach(cleanup);

    it('setelah masuk menampilkan kedua peran dan langsung mengirim pilihan', () => {
        render(<PilihPeran roles={roles()} />);

        expect(screen.getByRole('heading', { name: 'Pilih peran' })).toBeTruthy();
        expect(screen.queryByRole('link', { name: 'Kembali ke Beranda' })).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: /Auditor SPI/ }));

        expect(post.mock.calls[0].slice(0, 2)).toEqual(['/keamanan/pilih-peran', { role: 'auditor-spi' }]);
    });

    it('tombol terkunci selama pilihan dikirim dan pesan galat ditampilkan', () => {
        post.mockImplementation((url, data, options) => options.onStart());
        render(<PilihPeran roles={roles()} />);

        fireEvent.click(screen.getByRole('button', { name: /Kepala SPI/ }));
        expect(screen.getAllByRole('button').filter((button) => button.disabled).length).toBe(2);
        cleanup();

        post.mockImplementation((url, data, options) => options.onError({ role: 'Pilih salah satu peran Anda.' }));
        render(<PilihPeran roles={roles()} />);
        fireEvent.click(screen.getByRole('button', { name: /Kepala SPI/ }));
        expect(screen.getByText('Pilih salah satu peran Anda.')).toBeTruthy();
    });

    it('saat mengganti peran menandai peran yang dipakai', () => {
        render(<PilihPeran roles={roles('kepala-spi')} />);

        expect(screen.getByRole('heading', { name: 'Ganti peran' })).toBeTruthy();
        expect(screen.getByRole('button', { name: /Kepala SPI.*Dipakai sekarang/ })).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Kembali ke Beranda' }).getAttribute('href')).toBe('/dasbor');
    });
});
