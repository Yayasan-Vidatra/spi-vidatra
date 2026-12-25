import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Dasbor from '../../resources/js/pages/Dasbor';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href }) => <a href={href}>{children}</a>,
    usePage: () => ({ props: { auth: { user: { name: 'Rina', role: 'Kepala SPI', unread_notification_count: 0 } } } }),
}));
vi.mock('../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <main>{children}</main> }));

describe('Dasbor', () => {
    afterEach(cleanup);

    it('semua tenggat dan batas Piagam tampil sebagai tanggal Indonesia', () => {
        const item = { id: 1, name: 'Kas', status_label: 'Menunggu', request: 'Kas', unit: 'SMP', url: '/x' };
        const { container } = render(
            <Dasbor
                notifications={[]}
                escalations={{ total: 1, items: [{ ...item, hold_label: 'di unit', due_date: '2026-12-01', charter_deadline: '2026-12-15', escalated_at: '2026-12-16T00:00:00+00:00' }] }}
                followUps={{ overdue: [{ id: 1, name: 'LHA', assignment_code: 'A', unit: 'SMP', url: '/x', due_on: '2026-12-02' }], due_soon: [] }}
                overdueItems={{ total: 2, items: [{ ...item, due_date: '2026-12-03', days_late: 2 }, { ...item, id: 2, due_date: '2026-12-04', days_late: 1 }] }}
                unitRequests={[{ id: 1, name: 'Kas', url: '/x', due_date: '2026-12-30', is_past_due: false, item_count: 0, pending_count: 0, overdue_count: 0 }]}
            />,
        );

        for (const date of ['1 Des 2026 · 15 Des 2026', 'tenggat 1 Des 2026 · batas Piagam 15 Des 2026', 'Tenggat 2 Des 2026', '3 Des 2026 (lewat 2 hari)', '30 Des 2026']) {
            expect(container.textContent).toContain(date);
        }
        expect(container.textContent).not.toMatch(/\d{4}-\d{2}-\d{2}/);
        expect(container.textContent).toContain('tanpa daftar dokumen');
    });

    it('yang menunggu pengguna tampil sebagai kartu dengan jumlahnya, dan yang kosong disebut sudah aman', () => {
        const item = { id: 1, name: 'Buku besar', status_label: 'Diunggah', request: 'Dokumen kas', unit: 'SMP YPVDP', due_date: '2027-01-15', url: '/periksa' };
        render(
            <Dasbor
                notifications={[]}
                awaitingReview={{ total: 4, items: [item] }}
                outdatedLinks={{ total: 1, items: [{ id: 1, name: 'Rekening koran', unit: 'SMP YPVDP', folder: '03 Kertas Kerja', version_number: 1, newer_version_number: 2, url: '/folder' }] }}
                overdueItems={{ total: 0, items: [] }}
            />,
        );
        const tasks = within(screen.getByRole('region', { name: 'Menunggu Anda' }));

        expect(screen.getByText(/Ada 5 hal yang menunggu Anda/)).toBeTruthy();
        expect(tasks.getByRole('link', { name: /Buku besar dari SMP YPVDP.*3 lainnya di bawah.*Periksa/ }).getAttribute('href')).toBe('/periksa');
        expect(tasks.getByRole('link', { name: /Rekening koran di 03 Kertas Kerja masih versi 1/ }).getAttribute('href')).toBe('/folder');
        expect(tasks.getByText('Tidak ada dokumen yang lewat tenggat.')).toBeTruthy();
    });

    it('unit melihat dokumen yang harus dikirim, atau kabar bahwa tidak ada', () => {
        const request = { id: 1, name: 'Dokumen kas', url: '/ruang', due_date: '2027-01-15', is_past_due: false, item_count: 3, pending_count: 2, overdue_count: 0 };
        const { rerender } = render(<Dasbor notifications={[]} unitRequests={[request]} />);

        expect(screen.getByRole('link', { name: /Dokumen kas.*2 dokumen belum diunggah.*Kirim dokumen/ }).getAttribute('href')).toBe('/ruang');

        rerender(<Dasbor notifications={[]} unitRequests={[{ ...request, pending_count: 0 }]} />);
        expect(screen.getByText('Tidak ada dokumen yang perlu dikirim sekarang.')).toBeTruthy();
        expect(screen.queryByText(/yang menunggu Anda/)).toBeNull();
    });
});
