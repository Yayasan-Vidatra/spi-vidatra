import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Index from '../../../resources/js/pages/LogAudit/Index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePoll: () => ({ start: vi.fn(), stop: vi.fn() }),
    Link: ({ children, href }) => <a href={href}>{children}</a>,
    Form: ({ children, action, method }) => <form data-action={`${method} ${action}`}>{children({ errors: {}, processing: false })}</form>,
}));
vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <main>{children}</main> }));

const filters = { user_id: null, action: null, subject_type: null, from: null, to: null };
const log = {
    id: 1,
    occurred_at: '2027-02-01T01:00:00+00:00',
    user: 'Rina',
    active_role: 'Kepala SPI',
    action_label: 'Mengunggah',
    subject: { type: 'Berkas', id: 5, name: 'Kas.pdf' },
    ip_address: '10.0.0.5',
    properties: { active_role: 'kepala-spi', reason: 'Lengkap' },
    property_values: {},
};
const page = (props) => (
    <Index
        logs={{ data: [log], last_page: 1 }}
        filters={filters}
        options={{ users: [], actions: [], subjectTypes: [] }}
        lastVerification={null}
        verificationRunning={null}
        dailyCopy={null}
        googleReview={null}
        can={{ oversee: false }}
        {...props}
    />
);

describe('Log Audit', () => {
    afterEach(cleanup);

    it('setiap baris tampil di tabel dan sebagai kartu di HP dengan pelaku, peran, dan rinciannya', () => {
        const { container } = render(page());

        for (const view of ['gulir', 'kartu']) {
            const text = container.querySelector(`[data-tampilan="${view}"]`).textContent;
            for (const part of ['Mengunggah', 'Kas.pdf', 'Rina', 'sebagai Kepala SPI', '10.0.0.5', 'Alasan', 'Lengkap']) {
                expect(text).toContain(part);
            }
        }
        expect(screen.queryByRole('region', { name: 'Verifikasi rantai hash' })).toBeNull();
    });

    it('Dewan Pengawas melihat keadaan log, dan rantai yang putus menonjol', () => {
        const { container } = render(
            page({
                can: { oversee: true },
                lastVerification: { is_valid: false, broken_at_id: 12, checked_rows: 30, occurred_at: '2027-02-01T01:00:00+00:00', user: 'Sistem' },
                dailyCopy: { last: { failed: true, date: '2027-01-31', occurred_at: '2027-02-01T01:00:00+00:00', problems: ['Unggahan gagal.'] }, drive_configured: true, recipients: [] },
                googleReview: { last: null, is_overdue: true },
            }),
        );

        const verification = screen.getByRole('region', { name: 'Verifikasi rantai hash' });
        expect(within(verification).getByText('Putus di baris 12')).toBeTruthy();
        expect(verification.className).toContain('bg-bahaya-latar');
        expect(screen.getByText('Bermasalah untuk log 2027-01-31')).toBeTruthy();
        expect(screen.getByText(/Unggahan gagal\./)).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Catat hasil tinjauan' }));
        expect(container.querySelector('[data-action="post /log-audit/tinjauan-google"]')).toBeTruthy();
    });
});
