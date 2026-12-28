import { cleanup, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import DataTable, { CardRow } from '../../../resources/js/components/DataTable';

vi.mock('@inertiajs/react', () => ({
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const rows = [
    { id: 1, code: '2026-01-SMP-Audit Kas', unit: 'SMP YPVDP' },
    { id: 2, code: '2026-02-SD-Audit Aset', unit: 'SD YPVDP' },
];

const columns = [
    { header: 'Penugasan', rowHeader: true, cell: (row) => row.code },
    { header: 'Unit', cell: (row) => row.unit },
];

describe('DataTable', () => {
    afterEach(cleanup);

    it('menampilkan tabel di ≥768px dan kartu bertumpuk di bawah 768px', () => {
        const { container } = render(
            <DataTable columns={columns} rows={rows} card={(row) => <CardRow href={`/penugasan/${row.id}`} title={row.code} meta={row.unit} />} />,
        );

        const table = container.querySelector('[data-tampilan="tabel"]');
        const cards = container.querySelector('[data-tampilan="kartu"]');

        expect(table.className).toContain('max-md:hidden');
        expect(within(table).getAllByRole('row')).toHaveLength(3);
        expect(within(table).getByRole('rowheader', { name: '2026-01-SMP-Audit Kas' })).toBeTruthy();

        expect(cards.className).toContain('md:hidden');
        expect(within(cards).getAllByRole('listitem')).toHaveLength(2);
        expect(within(cards).getByRole('link', { name: /2026-02-SD-Audit Aset/ }).getAttribute('href')).toBe('/penugasan/2');
    });

    it('bergulir mendatar bila scroll dipakai, dengan kartu di HP hanya bila ada', () => {
        const { container, rerender } = render(<DataTable columns={columns} rows={rows} scroll minWidth={820} />);

        expect(container.querySelector('[data-tampilan="kartu"]')).toBeNull();
        expect(container.firstChild.className).not.toContain('max-md:hidden');
        expect(container.firstChild.className).toContain('overflow-x-auto');
        expect(screen.getByRole('table').parentElement.style.minWidth).toBe('820px');

        rerender(<DataTable columns={columns} rows={rows} card={(row) => <CardRow title={row.code} />} scroll minWidth={820} />);
        expect(container.querySelector('[data-tampilan="gulir"]').className).toContain('max-md:hidden');
        expect(container.querySelector('[data-tampilan="kartu"]').children).toHaveLength(2);
    });

    it('tanpa render kartu, tabel tidak disembunyikan di HP', () => {
        const { container } = render(<DataTable columns={columns} rows={rows} />);

        expect(container.querySelector('[data-tampilan]')).toBeNull();
        expect(screen.getAllByRole('row')).toHaveLength(3);
    });
});
