import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Index from '../../../resources/js/pages/SesiAktif/Index';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href }) => <a href={href}>{children}</a>,
    Form: ({ children, action, method }) => <form data-action={`${method} ${action}`}>{children({ errors: {}, processing: false })}</form>,
}));
vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <main>{children}</main> }));

const session = (key, device, isCurrent = false) => ({ key, device, user_agent: '', ip_address: '10.0.0.5', last_activity: '2027-02-01T01:00:00+00:00', is_current: isCurrent });
const user = (sessions) => ({ id: 4, name: 'Rina', email: 'rina@vidatra.sch.id', roles: 'Auditor SPI', sessions });

describe('Sesi Aktif', () => {
    afterEach(cleanup);

    it('mencabut satu sesi atau semuanya dengan alasan', () => {
        const { container } = render(<Index users={[user([session('abc', 'Chrome di Windows'), session('def', 'Chrome di Android')])]} />);

        fireEvent.click(screen.getByRole('button', { name: 'Cabut sesi Rina, Chrome di Android' }));
        expect(container.querySelector('[data-action="post /sesi-aktif/4/cabut"]')).toBeTruthy();
        expect(container.querySelector('input[name="session_key"]').value).toBe('def');
        expect(screen.getByLabelText('Alasan (wajib)')).toBeTruthy();
        fireEvent.click(screen.getByText('Batal'));

        fireEvent.click(screen.getByRole('button', { name: 'Cabut semua sesi Rina' }));
        expect(screen.getByText('Ya, cabut 2 sesi')).toBeTruthy();
        expect(container.querySelector('input[name="session_key"]')).toBeNull();
    });

    it('sesi yang sedang dipakai tidak bisa dicabut', () => {
        render(<Index users={[user([session('abc', 'Chrome di Windows', true)])]} />);

        expect(screen.getByText('Sesi Anda sekarang')).toBeTruthy();
        expect(screen.queryByRole('button', { name: /Cabut/ })).toBeNull();
    });
});
