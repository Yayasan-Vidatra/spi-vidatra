import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import BilahAtas, { initialsOf, NavigasiBawah } from '../../../resources/js/components/BilahAtas';
import BilahSamping from '../../../resources/js/components/BilahSamping';

let page;

vi.mock('@inertiajs/react', () => ({
    usePage: () => page,
    Link: ({ children, href, method, as, data, onClick, ...props }) => (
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

    it('menu samping menampilkan semua item yang diizinkan dan menandai yang aktif', () => {
        render(<BilahSamping />);

        const nav = screen.getByRole('navigation', { name: 'Navigasi utama' });

        expect(within(nav).getAllByRole('link').map((link) => link.textContent)).toEqual([
            'Beranda',
            'Penugasan',
            'Persetujuan',
            'Regulasi dan Templat',
            'Dibagikan kepada Saya',
            'Log Audit',
            'Sesi Aktif',
            'Tempat Sampah',
        ]);
        expect(within(nav).getByRole('link', { name: 'Log Audit' }).getAttribute('aria-current')).toBe('page');
        expect(within(nav).getByRole('link', { name: 'Beranda' }).getAttribute('aria-current')).toBeNull();
    });

    it('Bidang PIC dan jumlah yang menunggu diperiksa hanya tampil bagi yang berhak', () => {
        signIn({ viewDocumentRequests: true, manageDivisions: true });
        page.props.auth.user.awaiting_review_count = 3;
        render(<BilahSamping />);

        expect(screen.getByRole('link', { name: 'Bidang PIC' }).getAttribute('href')).toBe('/bidang-pic');
        expect(screen.getByRole('link', { name: /Permintaan Dokumen/ }).textContent).toBe('Permintaan Dokumen3 menunggu diperiksa');

        cleanup();
        signIn({ viewDocumentRequests: true });
        render(<BilahSamping />);

        expect(screen.queryByRole('link', { name: 'Bidang PIC' })).toBeNull();
        expect(screen.getByRole('link', { name: /Permintaan Dokumen/ }).textContent).toBe('Permintaan Dokumen');
    });

    it('menu samping memuat folder penugasan yang sedang dibuka', () => {
        const tree = { title: 'Audit Kas', unit: 'SMP YPVDP', href: '/penugasan/7', items: [{ id: 2, label: '03 Kertas Kerja', href: '/penugasan/7?folder=2', isActive: true }] };
        render(<BilahSamping tree={tree} />);

        const folder = screen.getByRole('link', { name: '03 Kertas Kerja' });
        expect(folder.getAttribute('href')).toBe('/penugasan/7?folder=2');
        expect(folder.getAttribute('aria-current')).toBe('true');
        expect(screen.getByRole('link', { name: /Audit Kas/ }).getAttribute('href')).toBe('/penugasan/7');
    });

    it('tombol Baru berisi tindakan halaman lebih dulu, lalu yang diizinkan untuk perannya', () => {
        const onClick = vi.fn();
        signIn({ createDocumentRequests: true, createAssignments: false });
        render(<BilahSamping pageActions={[{ label: 'Unggah berkas', onClick }, false, { label: 'Minta dokumen', href: '/permintaan-dokumen/buat?penugasan=7' }]} />);

        fireEvent.click(screen.getByRole('button', { name: 'Baru' }));

        const menu = screen.getByRole('group', { name: 'Baru' });
        expect(within(menu).getByRole('link', { name: 'Minta dokumen' }).getAttribute('href')).toBe('/permintaan-dokumen/buat?penugasan=7');
        expect(within(menu).queryByText('Penugasan baru')).toBeNull();
        expect(document.activeElement).toBe(within(menu).getByRole('button', { name: 'Unggah berkas' }));

        fireEvent.click(within(menu).getByRole('button', { name: 'Unggah berkas' }));
        expect(onClick).toHaveBeenCalledOnce();
        expect(screen.queryByRole('group', { name: 'Baru' })).toBeNull();

        cleanup();
        signIn({});
        render(<BilahSamping />);
        expect(screen.queryByRole('button', { name: 'Baru' })).toBeNull();
    });

    it('navigasi bawah HP memuat tiga menu pertama dan sisanya di Lainnya, yang ditutup dengan Escape', () => {
        render(<NavigasiBawah />);

        const bar = screen.getByRole('navigation', { name: 'Navigasi bawah' });
        expect(bar.className).toContain('lg:hidden');
        expect(within(bar).getAllByRole('link').map((link) => link.textContent)).toEqual(['Beranda', 'Penugasan', 'Persetujuan']);

        fireEvent.click(within(bar).getByRole('button', { name: 'Lainnya' }));

        const drawer = screen.getByRole('dialog', { name: 'Menu navigasi' });
        expect(within(drawer).getAllByRole('link')).toHaveLength(8);

        fireEvent.keyDown(document, { key: 'Escape' });
        expect(screen.queryByRole('dialog')).toBeNull();

        fireEvent.click(within(bar).getByRole('button', { name: 'Lainnya' }));
        fireEvent.click(within(screen.getByRole('dialog')).getByRole('link', { name: 'Penugasan' }));
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('navigasi bawah menampilkan semuanya bila menunya sedikit', () => {
        signIn({ viewDocumentRequests: true, viewSharedWithMe: true });
        render(<NavigasiBawah />);

        expect(screen.getAllByRole('link').map((link) => link.textContent)).toEqual(['Beranda', 'Permintaan', 'Dibagikan']);
        expect(screen.queryByRole('button', { name: 'Lainnya' })).toBeNull();
    });

    it('menandai notifikasi belum dibaca dan menampilkan inisial pada avatar', () => {
        signIn({ viewSharedWithMe: true, viewUnitRequests: true }, 3);
        render(<BilahAtas />);

        expect(screen.getByRole('link', { name: 'Notifikasi, ada yang belum dibaca' }).getAttribute('href')).toBe('/dasbor#notifikasi');
        expect(screen.queryByRole('searchbox', { name: 'Cari berkas' })).toBeNull();
        expect(screen.getByRole('button', { name: 'Menu akun' }).textContent).toBe('Dewan PengawasSD');

        cleanup();
        signIn();
        render(<BilahAtas />);
        expect(screen.getByRole('searchbox', { name: 'Cari berkas' })).toBeTruthy();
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
        expect(screen.getAllByText('Dewan Pengawas').length).toBeGreaterThan(0);
    });

    it('sebelum 2FA selesai hanya menampilkan logo dan tombol Keluar', () => {
        page = { url: '/dua-faktor', props: { auth: { isSignedIn: true, user: null, can: [] } } };
        render(<BilahAtas />);

        expect(screen.queryByRole('searchbox')).toBeNull();
        expect(screen.queryByRole('button', { name: 'Menu akun' })).toBeNull();
        expect(screen.getByText('Keluar')).toBeTruthy();
    });

    it('membuat inisial dari nama atau nama pengguna', () => {
        expect(initialsOf('Salsa Dewan')).toBe('SD');
        expect(initialsOf('admin.web.sosmed')).toBe('AW');
        expect(initialsOf('adminyayasan1')).toBe('AD');
    });
});
