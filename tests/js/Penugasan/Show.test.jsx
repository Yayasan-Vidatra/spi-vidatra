import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Show from '../../../resources/js/pages/Penugasan/Show';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, preserveScroll, preserveState, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { post: vi.fn() },
    Form: ({ children, action, method }) => (
        <form data-action={`${method} ${action}`}>{typeof children === 'function' ? children({ errors: {}, processing: false, progress: null }) : children}</form>
    ),
}));
// Tombol "Baru" dan pohon folder digambar kerangka halaman; di sini cukup isinya.
vi.mock('../../../resources/js/layouts/AppLayout', () => ({
    default: ({ children, newActions = [], tree }) => (
        <>
            <nav aria-label="Baru">
                {newActions.filter(Boolean).map((action) => (
                    <button key={action.label} type="button" data-href={action.href} onClick={action.onClick}>
                        {action.label}
                    </button>
                ))}
            </nav>
            <nav aria-label="Pohon folder">{tree?.items.map((item) => <a key={item.id} href={item.href} aria-current={item.isActive || undefined}>{item.label}</a>)}</nav>
            <main>{children}</main>
        </>
    ),
}));

const inPage = () => within(screen.getByRole('main'));
const openMenu = (name) => fireEvent.click(screen.getByRole('button', { name: `Tindakan untuk ${name}` }));

const folderCan = { createSubfolder: true, rename: false, move: false, archive: false, changeLabel: true };
const folder = (id, name, extra = {}) => ({
    id,
    parent_id: null,
    name,
    description: null,
    file_count: 0,
    link_count: 0,
    classification: 'internal',
    classification_label: 'Internal',
    is_protected: true,
    is_locked: false,
    allowed_labels: ['umum', 'internal'],
    allowed_child_labels: ['umum', 'internal'],
    can: folderCan,
    ...extra,
});
const folders = [
    folder(1, '02 Permintaan Dokumen'),
    folder(2, '03 Kertas Kerja', { description: 'KKA, catatan auditor', file_count: 3, link_count: 2 }),
    folder(3, 'KKA Kas', { parent_id: 2, can: { createSubfolder: true, rename: true, move: true, archive: true, changeLabel: true } }),
];
const opened = (id, extra = {}) => ({ id, name: 'x', is_locked: false, can: { upload: true, link: true }, sharing: null, files: [], links: [], ...extra });
const link = {
    id: 8,
    is_accessible: true,
    name: 'Laporan kas',
    extension: 'pdf',
    unit: 'SMP YPVDP',
    division: 'Bendahara',
    classification: 'internal',
    classification_label: 'Internal',
    version_number: 1,
    size: 2048,
    linked_by: 'Rina',
    linked_at: '2027-02-01T01:00:00+00:00',
    url: '/berkas/30?versi=5&tautan=8',
    is_reopened: false,
    newer_version_number: 2,
    can: { update: true, remove: true },
};
const request = {
    id: 5,
    name: 'Dokumen kas',
    due_date: '2027-02-10',
    is_past_due: false,
    status: 'terbuka',
    status_label: 'Terbuka',
    assignment_code: '2027-01-SMP-KAS',
    unit_count: 1,
    completed_unit_count: 0,
    progress: { requested: 1, accepted: 0, needs_fix: 0, overdue: 0, not_uploaded: 1, awaiting_review: 0, uploaded: 0 },
    url: '/permintaan-dokumen/5',
};

function renderShow(props = {}) {
    return render(
        <Show
            tab="dokumen"
            assignment={{ id: 7, code: '2027-01-SMP-KAS', title: 'Audit Kas', unit: 'SMP YPVDP', status: 'aktif', status_label: 'Aktif', start_date: '2027-01-05', end_date: null, team_lead: null }}
            folders={folders}
            requestsFolderId={1}
            requests={[]}
            requestCount={4}
            selectedFolder={null}
            uploadRules={{ max_size_mb: 50, max_files: 20, allowed_extensions: ['pdf'] }}
            archivedFolders={[]}
            members={[]}
            availableAuditors={[]}
            followUps={[]}
            followUpTypes={[{ value: 'a', label: 'LHA', delivered_label: 'Disampaikan', term_label: '14 hari' }]}
            can={{ close: false, reopen: false, manageMembers: false, manageFollowUps: false, viewDetails: true, createRequest: true }}
            {...props}
        />,
    );
}

afterEach(cleanup);

describe('Ruang Penugasan', () => {
    it('membuka daftar folder teratas dengan kegunaan dan jumlah isinya', () => {
        renderShow();

        expect(screen.getByRole('link', { name: 'Dokumen' }).getAttribute('aria-current')).toBe('page');
        expect(screen.getByRole('link', { name: 'Tindak Lanjut' }).getAttribute('href')).toBe('/penugasan/7?tab=tindak-lanjut');
        expect(screen.getByRole('link', { name: 'Laporan' }).getAttribute('href')).toBe('/penugasan/7/laporan');
        expect(screen.getByRole('heading', { level: 1 }).textContent).toBe('Audit Kas');
        expect(inPage().getByRole('link', { name: /03 Kertas Kerja/ }).getAttribute('href')).toBe('/penugasan/7?folder=2');
        expect(screen.getByText('KKA, catatan auditor')).toBeTruthy();
        expect(screen.getByText('3 berkas · 2 dokumen unit')).toBeTruthy();
        expect(screen.getByText('4 permintaan')).toBeTruthy();
        expect(screen.queryByText('KKA Kas')).toBeNull();
        expect(screen.queryByRole('button', { name: /Unggah/ })).toBeNull();
    });

    it('menampilkan tombol dan tindakan folder yang sama seperti Permintaan Dokumen', () => {
        renderShow({ selectedFolder: opened(2) });

        const newMenu = within(screen.getByRole('navigation', { name: 'Baru' }));
        expect(newMenu.getAllByRole('button').map((button) => button.textContent)).toEqual(['Unggah berkas', 'Folder baru', 'Ambil dokumen unit', 'Minta dokumen']);
        expect(screen.getByRole('heading', { level: 1 }).textContent).toBe('03 Kertas Kerja');
        expect(within(screen.getByRole('navigation', { name: 'Pohon folder' })).getByRole('link', { name: '03 Kertas Kerja' }).getAttribute('aria-current')).toBe('true');
        expect(screen.getByRole('link', { name: 'Ambil dokumen unit' }).getAttribute('href')).toBe('/penugasan/7/folder/2/tautkan');
        expect(screen.getByRole('button', { name: 'Unggah' })).toBeTruthy();

        fireEvent.click(newMenu.getByRole('button', { name: 'Folder baru' }));
        expect(document.querySelector('[data-action="post /penugasan/7/folder"]')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Batal', hidden: true }));

        openMenu('folder KKA Kas');
        for (const label of ['Ubah nama', 'Pindahkan', 'Ubah label', 'Arsipkan']) {
            expect(screen.getByRole('button', { name: `${label} folder KKA Kas` })).toBeTruthy();
        }
        fireEvent.click(screen.getByRole('button', { name: 'Arsipkan folder KKA Kas' }));
        expect(document.querySelector('[data-action="post /penugasan/7/folder/3/arsip"]')).toBeTruthy();
    });

    it('menjelaskan isi folder yang masih kosong dan memberi tombol mulai', () => {
        renderShow({ folders: folders.slice(0, 2), selectedFolder: opened(2) });

        expect(screen.getByText('Folder ini masih kosong. Isinya: KKA, catatan auditor.')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Unggah' })).toBeTruthy();
    });

    it('menampilkan tautan dengan unit, bidang, dan versinya, dan memperbaruinya hanya setelah dikonfirmasi', () => {
        renderShow({ selectedFolder: opened(2, { links: [link, { id: 9, is_accessible: false }] }) });

        expect(screen.getByRole('link', { name: 'Laporan kas' }).getAttribute('href')).toBe('/berkas/30?versi=5&tautan=8');
        expect(screen.getByText('versi 1 · 2 KB')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Laporan kas' }).closest('li').textContent).toContain('SMP YPVDPBendahara');
        expect(screen.getByText('Ada versi 2')).toBeTruthy();
        expect(screen.getByText('Dokumen tidak dapat dibuka')).toBeTruthy();

        expect(document.querySelector('[data-action="patch /penugasan/7/tautan/8"]')).toBeNull();
        openMenu('Laporan kas');
        fireEvent.click(screen.getByRole('button', { name: 'Pakai versi 2 Laporan kas' }));
        expect(document.querySelector('[data-action="patch /penugasan/7/tautan/8"]')).toBeTruthy();
        expect(screen.getByText('Pakai versi 2')).toBeTruthy();
    });

    it('menampilkan rincian dokumen yang dipilih dengan tindakannya', () => {
        renderShow({ selectedFolder: opened(2, { links: [link] }) });

        expect(screen.queryByRole('complementary', { name: 'Rincian' })).toBeNull();
        fireEvent.click(screen.getByText('versi 1 · 2 KB'));

        const details = within(screen.getByRole('complementary', { name: 'Rincian' }));
        expect(details.getByText('SMP YPVDP, Bendahara')).toBeTruthy();
        expect(details.getByRole('link', { name: 'Buka' }).getAttribute('href')).toBe('/berkas/30?versi=5&tautan=8');
        fireEvent.click(details.getByRole('button', { name: 'Lepas Laporan kas' }));
        expect(document.querySelector('[data-action="delete /penugasan/7/tautan/8"]')).toBeTruthy();

        fireEvent.click(details.getByRole('button', { name: 'Tutup rincian' }));
        expect(screen.queryByRole('complementary', { name: 'Rincian' })).toBeNull();
    });

    it('di layar kecil rinciannya terbuka sebagai dialog dari menu baris', () => {
        vi.stubGlobal('matchMedia', () => ({ matches: false }));
        renderShow({ selectedFolder: opened(2, { links: [link] }) });

        openMenu('Laporan kas');
        fireEvent.click(screen.getByRole('button', { name: 'Rincian Laporan kas' }));

        expect(screen.queryByRole('complementary', { name: 'Rincian' })).toBeNull();
        expect(document.querySelector('dialog').textContent).toContain('SMP YPVDP, Bendahara');
        vi.unstubAllGlobals();
    });

    it('memberi keterangan saat dokumen yang ditautkan dibuka lagi', () => {
        renderShow({ selectedFolder: opened(2, { links: [{ ...link, is_reopened: true, newer_version_number: null, can: { update: false, remove: false } }] }) });

        expect(screen.getByText('Sedang diperbaiki unit')).toBeTruthy();
        openMenu('Laporan kas');
        expect(screen.queryByRole('button', { name: /Lepas/ })).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Rincian Laporan kas' }));
        expect(screen.getByText(/tetap membuka versi 1/)).toBeTruthy();
    });

    it('menampilkan permintaan terkait di folder 02 bersama berkas lamanya', () => {
        const file = { id: 40, name: 'Lama.pdf', classification: 'internal', version_number: 1, size: 10, uploader: 'Rina', uploaded_at: '2027-02-01T01:00:00+00:00', scan_status: 'bersih', scan_status_label: 'Bersih', can: { delete: false } };
        renderShow({ requests: [request], selectedFolder: opened(1, { can: { upload: true, link: false }, files: [file] }) });

        expect(screen.getAllByRole('link', { name: /Dokumen kas/ })[0].getAttribute('href')).toBe('/permintaan-dokumen/5');
        expect(screen.getByRole('link', { name: 'Buat permintaan' }).getAttribute('href')).toBe('/permintaan-dokumen/buat?penugasan=7');
        expect(screen.getByRole('link', { name: 'Lama.pdf' })).toBeTruthy();
        expect(screen.queryByRole('link', { name: 'Ambil dokumen unit' })).toBeNull();
    });

    it('memisahkan permintaan, tim, dan tindak lanjut ke tabnya sendiri', () => {
        renderShow({ tab: 'permintaan' });
        expect(screen.getByText(/Belum ada permintaan dokumen untuk penugasan ini/)).toBeTruthy();
        expect(inPage().queryByText('03 Kertas Kerja')).toBeNull();
        cleanup();

        renderShow({ tab: 'tim' });
        expect(screen.getByText('Belum ada auditor yang ditunjuk.')).toBeTruthy();
        cleanup();

        const followUp = { id: 1, label: 'LHA', title: null, delivered_label: 'Disampaikan', delivered_on: '2027-01-10', due_on: '2027-01-24', term_label: '14 hari', completed_on: null, is_overdue: false, is_escalated: false };
        renderShow({ tab: 'tindak-lanjut', followUps: [followUp] });
        expect(screen.getByText(/Disampaikan 10 Jan 2027 · tenggat 24 Jan 2027/)).toBeTruthy();
    });

    it('tidak menampilkan tab kepada penerima share', () => {
        renderShow({ can: { viewDetails: false }, requestsFolderId: null });

        expect(screen.queryByRole('navigation', { name: 'Bagian penugasan' })).toBeNull();
        expect(within(screen.getByRole('main')).getByText('Anda melihat folder yang dibagikan kepada Anda di penugasan ini.')).toBeTruthy();
    });
});
