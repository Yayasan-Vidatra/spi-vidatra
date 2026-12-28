import { router } from '@inertiajs/react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Index from '../../../resources/js/pages/TempatSampah/Index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { post: vi.fn() },
    Link: ({ children, href }) => <a href={href}>{children}</a>,
    Form: ({ children, action, method }) => <form data-action={`${method} ${action}`}>{typeof children === 'function' ? children({ errors: {}, processing: false }) : children}</form>,
}));
vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <main>{children}</main> }));

const file = {
    id: 9,
    name: 'SOP lama.pdf',
    classification: 'internal',
    classification_label: 'Internal',
    folder: 'Regulasi',
    assignment_code: null,
    version_number: 1,
    deleted_by: 'Rina',
    deleted_at: '2027-02-01T01:00:00+00:00',
    ready_for_purge_at: '2027-03-03T01:00:00+00:00',
    is_ready_for_purge: false,
    is_in_closed_assignment: false,
    can: { restore: true, forceDelete: false, purgeRequestPending: false },
};
const show = (attributes) => render(<Index files={{ data: [{ ...file, ...attributes }], last_page: 1 }} retentionDays={30} />);
const openMenu = () => fireEvent.click(screen.getByRole('button', { name: 'Tindakan untuk SOP lama.pdf' }));

describe('Tempat Sampah', () => {
    afterEach(cleanup);

    it('berkas bisa dipulihkan, dan hapus permanen belum ditawarkan sebelum waktunya', () => {
        show();

        expect(screen.getByText('Bisa dihapus permanen mulai 3 Mar 2027')).toBeTruthy();
        openMenu();
        expect(screen.queryByRole('button', { name: /Ajukan hapus permanen/ })).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Pulihkan SOP lama.pdf' }));
        expect(router.post).toHaveBeenCalledWith('/tempat-sampah/9/pulihkan');
    });

    it('hapus permanen hanya diajukan, dengan alasan', () => {
        show({ is_ready_for_purge: true, can: { restore: true, forceDelete: true, purgeRequestPending: false } });

        openMenu();
        fireEvent.click(screen.getByRole('button', { name: 'Ajukan hapus permanen SOP lama.pdf' }));
        expect(screen.getByLabelText('Alasan (wajib)').closest('form').dataset.action).toBe('delete /tempat-sampah/9');
    });

    it('tanpa hak atau saat pengajuannya menunggu, tindakannya tidak ditawarkan', () => {
        show({ can: { restore: false, forceDelete: true, purgeRequestPending: true } });

        expect(screen.getByText('Menunggu persetujuan hapus permanen')).toBeTruthy();
        expect(screen.queryByRole('button', { name: /Tindakan untuk/ })).toBeNull();
    });
});
