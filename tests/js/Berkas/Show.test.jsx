import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Show from '../../../resources/js/pages/Berkas/Show';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    Form: ({ children }) => <form>{typeof children === 'function' ? children({ errors: {}, processing: false }) : children}</form>,
}));
vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <main>{children}</main> }));

const version = (id, number, isCurrent) => ({
    id,
    number,
    is_current: isCurrent,
    size: 10,
    sha256: 'abc',
    scan_status: 'bersih',
    scan_status_label: 'Bersih',
    uploader: 'Rina',
    uploaded_at: '2027-02-01T01:00:00+00:00',
    download_url: `/berkas/30/versi/${id}/unduh`,
    can: { restore: false },
});

const page = (props) => (
    <Show
        file={{ id: 30, name: 'Laporan kas.pdf', classification: 'internal', classification_label: 'Internal', folder_path: 'Bendahara', folder_url: '/penugasan/7?folder=2' }}
        preview={{ type: 'pdf', url: '/pratinjau' }}
        versions={[version(6, 2, true), version(5, 1, false)]}
        allowedLabels={[]}
        accessHistory={null}
        sharing={null}
        can={{}}
        {...props}
    />
);

afterEach(cleanup);

describe('Detail Berkas', () => {
    it('membuka versi yang ditautkan dan menunjukkan ada versi yang lebih baru', () => {
        render(page({ shownVersionId: 5, linkedFrom: '2027-01-SMP-KAS / 03 Kertas Kerja' }));

        expect(screen.getByText(/Anda membuka versi 1 yang ditautkan di 2027-01-SMP-KAS \/ 03 Kertas Kerja\./)).toBeTruthy();
        expect(screen.getByRole('heading', { name: 'Pratinjau versi 1' })).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Unduh versi 1' }).getAttribute('href')).toBe('/berkas/30/versi/5/unduh');
        expect(screen.getByRole('link', { name: 'Buka versi terkini' }).getAttribute('href')).toBe('/berkas/30');
    });

    it('membuka versi terkini tanpa keterangan tambahan', () => {
        render(page({ shownVersionId: 6, linkedFrom: null }));

        expect(screen.queryByText(/Anda membuka versi/)).toBeNull();
        expect(screen.getByRole('link', { name: 'Unduh versi terkini' })).toBeTruthy();
    });
});
