import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import BilahAtas, { initialsOf } from '../../../resources/js/components/BilahAtas';

let page;

vi.mock('@inertiajs/react', () => ({
    usePage: () => page,
    Link: ({ children, href, method, as, onClick, ...props }) => (
        <a
            href={href}
            onClick={(event) => {
                event.preventDefault();
                onClick?.(event);
            }}
            {...props}
        >
            {children}
        </a>
    ),
    Form: ({ children, onSuccess, ...props }) => <form {...props}>{children}</form>,
}));

const allPermissions = {
    viewAssignments: true,
    viewUnitRequests: false,
    viewApprovals: true,
    viewAuditLog: true,
    viewGeneralFolders: true,
    viewSharedWithMe: true,
    viewActiveSessions: true,
    searchFiles: true,
};

function signIn(can = allPermissions, unread = 0) {
    page = {
        url: '/log-audit?halaman=2',
        props: {
            auth: {
                isSignedIn: true,
                user: { name: 'Salsa Dewan', email: 'salsa@vidatra.sch.id', role: 'Dewan Pengawas', unread_notification_count: unread },
                can,
            },
        },
    };
}

describe('BilahAtas', () => {
    beforeEach(() => signIn());
    afterEach(cleanup);

    it('menampilkan lima item pertama yang diizinkan di bilah dan sisanya di menu Lainnya', () => {
        render(<BilahAtas />);

        const desktopNav = screen.getByRole('navigation', { name: 'Navigasi utama' });
        const barLinks = within(desktopNav).getAllByRole('link').map((link) => link.textContent);

        expect(barLinks).toEqual(['Dasbor', 'Penugasan', 'Persetujuan', 'Log Audit', 'Regulasi dan Templat']);
        expect(within(desktopNav).getByRole('link', { name: 'Log Audit' }).getAttribute('aria-current')).toBe('page');
        expect(within(desktopNav).queryByRole('link', { name: 'Permintaan untuk Unit' })).toBeNull();

        fireEvent.click(within(desktopNav).getByRole('button', { name: /Lainnya/ }));

        expect(within(desktopNav).getAllByRole('link').map((link) => link.textContent)).toContain('Tempat Sampah');
    });

    it('menampilkan Bidang PIC di menu Lainnya hanya bagi yang boleh mengaturnya', () => {
        const kepalaSpi = { viewAssignments: true, viewAuditLog: true, viewGeneralFolders: true, searchFiles: true };
        signIn({ ...kepalaSpi, manageDivisions: true });
        render(<BilahAtas />);

        const desktopNav = screen.getByRole('navigation', { name: 'Navigasi utama' });

        expect(within(desktopNav).queryByRole('link', { name: 'Bidang PIC' })).toBeNull();
        fireEvent.click(within(desktopNav).getByRole('button', { name: /Lainnya/ }));
        expect(within(desktopNav).getByRole('link', { name: 'Bidang PIC' }).getAttribute('href')).toBe('/bidang-pic');

        cleanup();
        signIn({ ...kepalaSpi, manageDivisions: false });
        render(<BilahAtas />);

        expect(screen.queryByRole('button', { name: /Lainnya/ })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Bidang PIC' })).toBeNull();
    });

    it('tombol menu (di bawah 1024px) membuka drawer berisi semua item dan kolom cari, lalu Escape menutupnya', () => {
        render(<BilahAtas />);

        const menuButton = screen.getByRole('button', { name: 'Buka menu' });

        expect(menuButton.className).toContain('lg:hidden');
        expect(screen.getByRole('navigation', { name: 'Navigasi utama' }).className).toContain('max-lg:hidden');
        expect(screen.queryByRole('dialog')).toBeNull();

        fireEvent.click(menuButton);

        const drawer = screen.getByRole('dialog', { name: 'Menu navigasi' });

        expect(within(drawer).getAllByRole('link').map((link) => link.textContent)).toEqual([
            'Dasbor',
            'Penugasan',
            'Persetujuan',
            'Log Audit',
            'Regulasi dan Templat',
            'Dibagikan kepada Saya',
            'Sesi Aktif',
            'Tempat Sampah',
        ]);
        expect(within(drawer).getByRole('searchbox', { name: 'Cari berkas' })).toBeTruthy();

        fireEvent.keyDown(document, { key: 'Escape' });

        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('drawer tertutup saat tombol Tutup menu atau satu item diklik', () => {
        render(<BilahAtas />);

        fireEvent.click(screen.getByRole('button', { name: 'Buka menu' }));
        fireEvent.click(screen.getByRole('button', { name: 'Tutup menu' }));
        expect(screen.queryByRole('dialog')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Buka menu' }));
        fireEvent.click(within(screen.getByRole('dialog')).getByRole('link', { name: 'Penugasan' }));
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('menandai notifikasi belum dibaca dan menampilkan inisial pada avatar', () => {
        signIn({ viewSharedWithMe: true, viewUnitRequests: true }, 3);
        render(<BilahAtas />);

        expect(screen.getByRole('link', { name: 'Notifikasi, ada yang belum dibaca' }).getAttribute('href')).toBe('/dasbor#notifikasi');
        expect(screen.queryByRole('link', { name: 'Cari berkas' })).toBeNull();
        expect(screen.getByRole('button', { name: 'Menu akun' }).textContent).toBe('SD');
        expect(within(screen.getByRole('navigation', { name: 'Navigasi utama' })).queryByRole('button', { name: /Lainnya/ })).toBeNull();
    });

    it('pemegang dua peran selalu melihat peran aktifnya dan mengganti peran dari menu akun', () => {
        signIn();
        page.props.auth.user.role = 'Auditor SPI';
        page.props.auth.user.roles = [
            { slug: 'kepala-spi', name: 'Kepala SPI', is_active: false },
            { slug: 'auditor-spi', name: 'Auditor SPI', is_active: true },
        ];
        render(<BilahAtas />);

        expect(screen.getByRole('banner').textContent).toContain('Bekerja sebagai Auditor SPI');

        fireEvent.click(screen.getByRole('button', { name: 'Menu akun' }));

        const choices = screen.getByRole('group', { name: 'Peran' });
        expect(choices.querySelector('[aria-current="true"]').textContent).toBe('Auditor SPI');
        expect(within(choices).getAllByRole('link').map((link) => link.textContent)).toEqual(['Ganti ke Kepala SPI']);
        expect(within(choices).getByRole('link').getAttribute('href')).toBe('/keamanan/pilih-peran');
    });

    it('akun satu peran tidak melihat pilihan peran', () => {
        signIn();
        page.props.auth.user.roles = [];
        render(<BilahAtas />);

        expect(screen.getByRole('banner').textContent).not.toContain('Bekerja sebagai');
        fireEvent.click(screen.getByRole('button', { name: 'Menu akun' }));
        expect(screen.queryByRole('group', { name: 'Peran' })).toBeNull();
        expect(screen.getByText('Dewan Pengawas')).toBeTruthy();
    });

    it('sebelum 2FA selesai hanya menampilkan logo dan tombol Keluar', () => {
        page = { url: '/dua-faktor', props: { auth: { isSignedIn: true, user: null, can: [] } } };
        render(<BilahAtas />);

        expect(screen.queryByRole('navigation')).toBeNull();
        expect(screen.queryByRole('button', { name: 'Buka menu' })).toBeNull();
        expect(screen.getByText('Keluar')).toBeTruthy();
    });

    it('membuat inisial dari nama atau nama pengguna', () => {
        expect(initialsOf('Salsa Dewan')).toBe('SD');
        expect(initialsOf('admin.web.sosmed')).toBe('AW');
        expect(initialsOf('adminyayasan1')).toBe('AD');
    });
});
