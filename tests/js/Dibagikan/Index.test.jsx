import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Index from '../../../resources/js/pages/Dibagikan/Index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <div>{children}</div> }));

afterEach(cleanup);

const share = { id: 1, name: 'Piagam.pdf', classification: 'internal', assignment_code: null, permission_label: 'Baca', expires_on: '2026-12-31', shared_by: 'Kepala SPI', url: null };

describe('Dibagikan/Index', () => {
    it('menampilkan berkas yang dibagikan satu kali, langsung sebagai tautan baca', () => {
        render(<Index shares={[{ ...share, type: 'berkas', files: [{ id: 9, name: 'Piagam.pdf', url: '/dibagikan/berkas/9', note: null }] }]} />);

        expect(screen.getAllByText('Piagam.pdf')).toHaveLength(1);
        expect(screen.getByRole('link', { name: 'Piagam.pdf' }).getAttribute('href')).toBe('/dibagikan/berkas/9');
    });

    it('menyebut alasan berkas belum bisa dibaca', () => {
        render(<Index shares={[{ ...share, type: 'berkas', files: [{ id: 9, name: 'Piagam.pdf', url: null, note: 'Menunggu pindai' }] }]} />);

        expect(screen.queryByRole('link', { name: 'Piagam.pdf' })).toBeNull();
        expect(screen.getByText(/Menunggu pindai/)).toBeTruthy();
    });

    it('tetap menampilkan isi folder yang dibagikan', () => {
        render(<Index shares={[{ ...share, type: 'folder', name: 'Regulasi', files: [{ id: 9, name: 'Piagam.pdf', url: '/dibagikan/berkas/9', note: null }] }]} />);

        expect(screen.getByText('Regulasi')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Piagam.pdf' })).toBeTruthy();
    });
});
