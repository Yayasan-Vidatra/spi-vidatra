import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Index from '../../../resources/js/pages/FolderUmum/Index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { post: vi.fn() },
    Link: ({ children, href, only, preserveState, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    Form: ({ children, action, method }) => <form data-action={`${method} ${action}`}>{typeof children === 'function' ? children({ errors: {}, processing: false }) : children}</form>,
}));
vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <main>{children}</main> }));

const folders = [
    { id: 1, name: 'Regulasi', classification: 'internal', classification_label: 'Internal' },
    { id: 2, name: 'Templat', classification: 'internal', classification_label: 'Internal' },
];
const file = {
    id: 40,
    name: 'Piagam.pdf',
    classification: 'internal',
    classification_label: 'Internal',
    version_number: 1,
    size: 2048,
    uploader: 'Rina',
    uploaded_at: '2027-02-01T01:00:00+00:00',
    scan_status: 'bersih',
    scan_status_label: 'Bersih',
    can: { delete: true },
};
const opened = (can) => ({ id: 1, name: 'Regulasi', is_locked: false, can, sharing: null, files: [file] });
const rules = { allowed_extensions: ['pdf'], max_size_mb: 50, max_files: 10 };

describe('Regulasi dan Templat', () => {
    afterEach(cleanup);

    it('berpindah folder dan membuka rincian berkas dengan konfirmasi hapus', () => {
        render(<Index folders={folders} selectedFolder={opened({ upload: true })} uploadRules={rules} />);

        const nav = within(screen.getByRole('navigation', { name: 'Folder umum' }));
        expect(nav.getByRole('link', { name: 'Regulasi' }).getAttribute('aria-current')).toBe('true');
        expect(nav.getByRole('link', { name: 'Templat' }).getAttribute('href')).toBe('/folder-umum?folder=2');
        expect(screen.getByRole('button', { name: 'Unggah' })).toBeTruthy();

        fireEvent.click(screen.getByText('v1 · 2 KB'));
        fireEvent.click(within(screen.getByRole('complementary', { name: 'Rincian' })).getByRole('button', { name: 'Hapus Piagam.pdf' }));

        expect(document.querySelector('[data-action="delete /berkas/40"]').textContent).toContain('Piagam.pdf');
    });

    it('pembaca tidak melihat tombol unggah dan hapus', () => {
        render(<Index folders={folders} selectedFolder={{ ...opened({ upload: false }), files: [{ ...file, can: { delete: false } }] }} uploadRules={rules} />);

        expect(screen.queryByRole('button', { name: 'Unggah' })).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Tindakan untuk Piagam.pdf' }));
        expect(screen.getByRole('button', { name: 'Rincian Piagam.pdf' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: /Hapus/ })).toBeNull();
    });
});
