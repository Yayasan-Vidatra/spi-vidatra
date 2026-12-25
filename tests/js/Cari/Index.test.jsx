import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Index from '../../../resources/js/pages/Cari/Index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    Form: ({ children, action, method, onSuccess, ...props }) => (
        <form data-action={`${method} ${action}`} {...props}>
            {children({ errors: {}, processing: false })}
        </form>
    ),
}));
vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <main>{children}</main> }));

const options = { classifications: [{ value: 'umum', label: 'Umum' }], units: [{ id: 1, name: 'SMP YPVDP' }], years: [2027], assignments: [{ id: 7, code: '2027-01-SMP-KAS' }] };
const noFilters = { q: null, classification: null, unit_id: null, year: null, assignment_id: null };
const file = { id: 3, name: 'Kas.pdf', classification: 'rahasia', classification_label: 'Rahasia', folder: 'Bendahara', is_archived: false, assignment_code: '2027-01-SMP-KAS', unit: 'SMP YPVDP', year: 2027, version_number: 2, scan_status: 'bersih', scan_status_label: 'Bersih' };

describe('Cari berkas', () => {
    afterEach(cleanup);

    it('hasil menampilkan lokasi, unit, dan label Rahasia', () => {
        render(<Index filters={{ ...noFilters, q: 'kas' }} results={{ data: [file], total: 1, last_page: 1 }} options={options} />);

        expect(screen.getByRole('heading', { level: 1 }).textContent).toBe('Hasil untuk "kas"');
        const row = screen.getByRole('link', { name: 'Kas.pdf' }).closest('li');
        expect(row.textContent).toContain('2027-01-SMP-KAS › Bendahara');
        expect(row.textContent).toContain('SMP YPVDP');
        expect(row.textContent).toContain('Rahasia');
    });

    it('saringan mempertahankan kata kuncinya, terlipat di HP dengan jumlah yang dipakai', () => {
        const { container } = render(<Index filters={{ ...noFilters, q: 'kas & bank', unit_id: 1 }} results={{ data: [], total: 0, last_page: 1 }} options={options} />);

        expect(container.querySelector('input[name="q"]').value).toBe('kas & bank');
        expect(screen.getByRole('link', { name: 'Hapus saringan' }).getAttribute('href')).toBe('/cari?q=kas%20%26%20bank');

        const toggle = screen.getByRole('button', { name: 'Saring (1)' });
        expect(container.querySelector('#saringan').className).toContain('max-md:hidden');
        fireEvent.click(toggle);
        expect(toggle.getAttribute('aria-expanded')).toBe('true');
        expect(container.querySelector('#saringan').className).not.toContain('max-md:hidden');
    });
});
