import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Show from '../../../resources/js/pages/Laporan/Show';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, className }) => (
        <a href={href} className={className}>
            {children}
        </a>
    ),
}));
vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <main>{children}</main> }));

const cell = (text, extra = {}) => ({ text, notes: [], tone: null, url: null, ...extra });
const report = {
    kind: 'Laporan Permintaan Dokumen',
    title: 'Pemeriksaan kas',
    has_confidential: false,
    facts: [{ label: 'Tenggat', value: '5 Maret 2027' }],
    totals: [{ label: 'Diminta', value: '4' }],
    totals_note: 'Angka ini termasuk 2 dokumen Rahasia yang nama dan rinciannya tidak ditampilkan.',
    sections: [
        {
            title: 'Dokumen per unit',
            tables: [
                {
                    title: 'SMP YPVDP',
                    notes: ['Terbuka'],
                    columns: ['Dokumen', 'Status'],
                    rows: [[cell('Laporan kas', { url: '/tujuan' }), cell('Menunggu', { notes: ['Terlambat'], tone: 'bahaya' })]],
                    empty: null,
                },
                { title: 'SD YPVDP', notes: ['Isi unit ini Rahasia: 2 dokumen, tidak ditampilkan.'], columns: [], rows: [], empty: null },
            ],
        },
        { title: 'Eskalasi', tables: [{ title: null, notes: [], columns: ['Dokumen'], rows: [], empty: 'Tidak ada eskalasi.' }] },
    ],
};
const back = { href: '/permintaan-dokumen/1', label: 'Kembali ke permintaan' };

describe('Laporan', () => {
    afterEach(cleanup);

    it('menampilkan isi laporan dan tombol ekspor bagi yang berhak', () => {
        const { container } = render(<Show report={report} back={back} exportUrl="/permintaan-dokumen/1/laporan/pdf" watermark={null} />);

        expect(screen.getByRole('link', { name: 'Ekspor PDF' }).getAttribute('href')).toBe('/permintaan-dokumen/1/laporan/pdf');
        expect(container.querySelector('[data-tampilan="watermark"]')).toBeNull();

        const table = screen.getByRole('table', { name: 'SMP YPVDP' });
        expect(within(table).getByRole('rowheader', { name: 'Laporan kas' })).toBeTruthy();
        expect(within(table).getByRole('link', { name: 'Laporan kas' }).getAttribute('href')).toBe('/tujuan');
        expect(within(table).getByText('Terlambat')).toBeTruthy();
        expect(screen.getByText('Isi unit ini Rahasia: 2 dokumen, tidak ditampilkan.')).toBeTruthy();
        expect(screen.getByText('Tidak ada eskalasi.')).toBeTruthy();
        expect(screen.getByText(/termasuk 2 dokumen Rahasia/)).toBeTruthy();
        expect(screen.queryByText(/Mode baca saja/)).toBeNull();
    });

    it('laporan permintaan menampilkan kemajuannya dengan semua angka, termasuk yang nol', () => {
        const progress = { requested: 6, accepted: 4, needs_fix: 0, overdue: 0, not_uploaded: 1, awaiting_review: 1, uploaded: 5 };
        render(<Show report={{ ...report, progress, totals: [...report.totals, { label: 'Di luar daftar', value: '2' }] }} back={back} exportUrl={null} watermark={null} />);

        const summary = within(screen.getByRole('region', { name: 'Ringkasan' }));
        expect(summary.getByText('4 dari 6')).toBeTruthy();
        expect(summary.getAllByRole('listitem').map((entry) => entry.textContent)).toEqual([
            '4 diterima',
            '1 menunggu diperiksa',
            '0 perlu perbaikan',
            '1 belum diunggah',
            '0 terlambat',
            '2 di luar daftar',
        ]);
    });

    it('Pengurus Yayasan membaca dengan watermark, tanpa ekspor, dan isinya tidak ikut tercetak', () => {
        const { container } = render(<Show report={report} back={back} exportUrl={null} watermark="Ketua · ketua@vidatra.sch.id · 01-03-2027 10:00 WITA" />);
        const watermark = container.querySelector('[data-tampilan="watermark"]');

        expect(screen.queryByRole('link', { name: 'Ekspor PDF' })).toBeNull();
        expect(watermark.textContent).toContain('ketua@vidatra.sch.id · 01-03-2027 10:00 WITA');
        expect(watermark.getAttribute('aria-hidden')).toBe('true');
        expect(watermark.parentElement.className).toContain('print:hidden');
        expect(watermark.parentElement.className).toContain('select-none');
        expect(screen.getByText(/mencetak tidak diizinkan/)).toBeTruthy();
    });
});
