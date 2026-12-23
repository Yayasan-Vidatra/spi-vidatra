import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Dasbor from '../../resources/js/pages/Dasbor';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href }) => <a href={href}>{children}</a>,
    usePage: () => ({ props: { auth: { user: { role: 'Kepala SPI', unread_notification_count: 0 } } } }),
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
                overdueItems={{ total: 1, items: [{ ...item, due_date: '2026-12-03', days_late: 2 }] }}
                unitRequests={[{ id: 1, name: 'Kas', url: '/x', due_date: '2026-12-30', is_past_due: false, item_count: 0, pending_count: 0, overdue_count: 0 }]}
            />,
        );

        for (const date of ['1 Des 2026 · 15 Des 2026', 'tenggat 1 Des 2026 · batas Piagam 15 Des 2026', 'Tenggat 2 Des 2026', '3 Des 2026 (lewat 2 hari)', '30 Des 2026']) {
            expect(container.textContent).toContain(date);
        }
        expect(container.textContent).not.toMatch(/\d{4}-\d{2}-\d{2}/);
        expect(container.textContent).toContain('tanpa daftar dokumen');
    });
});
