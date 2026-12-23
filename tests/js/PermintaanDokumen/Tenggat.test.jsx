import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Index from '../../../resources/js/pages/PermintaanDokumen/Index';
import Show from '../../../resources/js/pages/PermintaanDokumen/Show';

vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: ({ children, href }) => <a href={href}>{children}</a>, Form: () => null }));
vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <main>{children}</main> }));

const progress = { requested: 1, accepted: 1, overdue: 0, needs_fix: 0, awaiting_review: 0, not_uploaded: 0, uploaded: 0 };
const batch = { id: 1, name: 'Pemeriksaan kas', due_date: '2026-12-30', is_past_due: true, url: '/permintaan-dokumen/1', unit_count: 1, completed_unit_count: 1, progress, creator: 'Dimas' };
const pages = {
    'daftar H-15': (status) => <Index tab="arsip" isUnitView={false} batches={[{ ...batch, status }]} can={{ create: false }} />,
    'halaman permintaan H-17': (status) => <Show batch={{ ...batch, status }} rooms={[]} holidays={{}} can={{ conduct: false }} />,
};

describe.each(Object.entries(pages))('Tenggat di %s', (_, page) => {
    afterEach(cleanup);

    it('tampil sebagai tanggal Indonesia dan ditandai bila permintaan terbuka sudah lewat tenggat', () => {
        const { container } = render(page('terbuka'));

        expect(container.textContent).toContain('30 Des 2026');
        expect(container.textContent).not.toContain('2026-12-30');
        expect(screen.getAllByText('(sudah lewat)').length).toBeGreaterThan(0);
    });

    it('tidak ditandai lewat bila permintaan sudah selesai', () => {
        const { container } = render(page('selesai'));

        expect(container.textContent).toContain('30 Des 2026');
        expect(screen.queryByText('(sudah lewat)')).toBeNull();
    });
});
