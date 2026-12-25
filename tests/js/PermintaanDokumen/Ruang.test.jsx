import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Ruang from '../../../resources/js/pages/PermintaanDokumen/Ruang';

const uploadForm = { data: { file: null }, errors: {}, processing: false, progress: null, setData: vi.fn(), clearErrors: vi.fn(), reset: vi.fn(), post: vi.fn() };

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { post: vi.fn() },
    useForm: () => uploadForm,
    Form: ({ children, action, method }) => (
        <form data-action={`${method} ${action}`}>{typeof children === 'function' ? children({ errors: {}, processing: false, progress: null }) : children}</form>
    ),
}));
vi.mock('../../../resources/js/layouts/AppLayout', () => ({
    default: ({ children, newActions = [] }) => (
        <>
            <nav aria-label="Baru">
                {newActions.filter(Boolean).map((action) => (
                    <button key={action.label} type="button" onClick={action.onClick}>
                        {action.label}
                    </button>
                ))}
            </nav>
            <main>{children}</main>
        </>
    ),
}));

const openMenu = (name) => fireEvent.click(screen.getByRole('button', { name: `Tindakan untuk ${name}` }));

const can = { upload: true, createSubfolder: true, rename: true, move: true, archive: true };
const bendahara = { id: 5, name: 'Bendahara', classification: 'internal', classification_label: 'Internal', file_count: 0, can: { ...can, rename: false, move: false, archive: false } };
const oktober = { ...bendahara, id: 6, name: 'Oktober', can };
const item = {
    id: 9,
    name: 'Laporan kas',
    description: null,
    status: 'menunggu',
    status_label: 'Menunggu',
    division: 'Bendahara',
    formats: ['PDF'],
    accept: '.pdf',
    is_overdue: false,
    is_locked: false,
    is_submitted_late: false,
    can_upload: true,
    can_review: false,
    file: null,
};
const file = {
    id: 30,
    name: 'Nota.pdf',
    url: '/berkas/30',
    classification: 'internal',
    classification_label: 'Internal',
    size: 2048,
    version_number: 1,
    uploader: 'Rina',
    uploaded_at: '2027-02-01T01:00:00+00:00',
    scan_status: 'bersih',
    scan_status_label: 'Bersih',
    item: { id: 31, name: 'Nota', status: 'diunggah', status_label: 'Diunggah', can_review: false, is_locked: false },
    can: { tidy: true, delete: true },
};

function renderRoom(props = {}) {
    return render(
        <Ruang
            batch={{ id: 1, name: 'Pemeriksaan kas', description: null, due_date: '2027-02-10', is_past_due: false, is_read_only: false }}
            room={{ id: 3, unit: 'SMP YPVDP', status: 'terbuka', status_label: 'Terbuka' }}
            isUnitView
            today="2027-02-01"
            holidays={{}}
            items={[item]}
            folder={bendahara}
            breadcrumb={[{ id: 5, name: 'Bendahara' }]}
            subfolders={[]}
            files={[]}
            divisionFolders={[
                { id: 5, parent_id: 2, name: 'Bendahara' },
                { id: 6, parent_id: 5, name: 'Oktober' },
            ]}
            uploadRules={{ allowed_extensions: ['pdf'], max_size_mb: 50, max_files: 10 }}
            maxNoteLength={1000}
            {...props}
        />,
    );
}

describe('Ruang permintaan dokumen', () => {
    afterEach(() => {
        cleanup();
        vi.clearAllMocks();
        uploadForm.data = { file: null };
    });

    it('folder kosong menjelaskan cara mulai dan punya tombolnya', () => {
        renderRoom();

        expect(screen.getByText('Folder ini masih kosong. Unggah berkas atau buat folder untuk mulai.')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Folder baru' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Unggah berkas' })).toBeTruthy();
    });

    it('dokumen yang diminta punya tombol unggahnya sendiri, dan berkasnya terkirim setelah dikonfirmasi', () => {
        renderRoom();
        const file = new File(['isi'], 'Kas.pdf');

        fireEvent.change(screen.getByLabelText('Berkas untuk Laporan kas'), { target: { files: [file] } });
        expect(uploadForm.setData).toHaveBeenCalledWith('file', file);
        expect(uploadForm.post).not.toHaveBeenCalled();
        expect(screen.queryByLabelText('Foto dokumen untuk Laporan kas')).toBeNull();

        cleanup();
        uploadForm.data = { file };
        renderRoom({ items: [{ ...item, status: 'perlu_perbaikan' }] });
        fireEvent.click(screen.getByRole('button', { name: 'Kirim perbaikan' }));
        expect(uploadForm.post.mock.calls[0][0]).toBe('/permintaan-dokumen/1/ruang/3/dokumen/9');
    });

    it('memotret dokumen hanya ditawarkan bila gambar diterima', () => {
        renderRoom({ items: [{ ...item, accept: '.pdf,.jpg' }] });

        expect(screen.getByLabelText('Foto dokumen untuk Laporan kas').getAttribute('capture')).toBe('environment');
    });

    it('unit melihat yang harus dikerjakan lebih dulu, sedangkan tim SPI memakai urutan permintaan', () => {
        const items = [
            { ...item, id: 1, name: 'Sudah', status: 'diterima' },
            { ...item, id: 2, name: 'Belum' },
            { ...item, id: 3, name: 'Perbaiki', status: 'perlu_perbaikan' },
        ];
        const names = () => screen.getAllByRole('heading', { level: 3 }).map((heading) => heading.textContent);

        renderRoom({ items });
        expect(names()).toEqual(['Perbaiki', 'Belum', 'Sudah']);
        cleanup();

        renderRoom({ items, isUnitView: false });
        expect(names()).toEqual(['Sudah', 'Belum', 'Perbaiki']);
    });

    it('auditor memeriksa di bawah dokumennya, dengan Terima atau Minta perbaikan sebagai hasilnya', () => {
        renderRoom({ isUnitView: false, items: [{ ...item, status: 'diunggah', can_review: true, can_upload: false, version_id: 4 }] });

        fireEvent.click(screen.getByRole('button', { name: 'Periksa Laporan kas' }));

        const accept = screen.getByRole('button', { name: 'Terima' });
        const reject = screen.getByRole('button', { name: 'Minta perbaikan' });
        expect(accept.closest('form').dataset.action).toBe('post /permintaan-dokumen/1/ruang/3/dokumen/9/periksa');
        expect([accept.name, accept.value, reject.name, reject.value]).toEqual(['result', 'diterima', 'result', 'perlu_perbaikan']);
        expect(screen.queryByRole('dialog')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Batal' }));
        expect(screen.queryByRole('button', { name: 'Terima' })).toBeNull();
    });

    it('tim SPI berpindah unit dari daftar di samping; ruang Rahasia yang tertutup bukan tautan', () => {
        const progress = { requested: 1, accepted: 0, needs_fix: 0, overdue: 0, not_uploaded: 1, awaiting_review: 0, uploaded: 0 };
        const rooms = [
            { id: 3, unit: 'SMP YPVDP', status_label: 'Terbuka', progress, url: '/ruang/3' },
            { id: 4, unit: 'SD YPVDP', status_label: 'Terbuka', progress, url: null },
        ];
        renderRoom({ isUnitView: false, rooms });

        const rail = screen.getByRole('navigation', { name: 'Unit di permintaan ini' });
        const links = [...rail.querySelectorAll('a')];
        expect(links.map((link) => [link.getAttribute('href'), link.getAttribute('aria-current')])).toEqual([['/ruang/3', 'page']]);
        expect(rail.textContent).toContain('Isinya Rahasia.');
    });

    it('semua perapian tersedia lewat tombol', () => {
        renderRoom({ subfolders: [oktober], files: [file] });

        openMenu('folder Oktober');
        for (const name of ['Ubah nama folder Oktober', 'Pindahkan folder Oktober', 'Hapus folder Oktober']) {
            expect(screen.getByRole('button', { name })).toBeTruthy();
        }

        openMenu('Nota.pdf');
        for (const name of ['Ubah nama Nota.pdf', 'Pindahkan Nota.pdf', 'Hapus Nota.pdf']) {
            expect(screen.getByRole('button', { name })).toBeTruthy();
        }

        fireEvent.click(screen.getByRole('button', { name: 'Ubah nama Nota.pdf' }));
        expect(screen.getByLabelText(/Nama berkas/).value).toBe('Nota');
        expect(screen.getByRole('button', { name: 'Simpan', hidden: true }).closest('form').dataset.action).toBe('patch /permintaan-dokumen/1/ruang/3/berkas/30');
    });

    it('dokumen yang sudah diterima dan ruang baca saja tidak menawarkan perubahan', () => {
        const none = { upload: false, createSubfolder: false, rename: false, move: false, archive: false };
        renderRoom({
            batch: { id: 1, name: 'Pemeriksaan kas', description: null, due_date: '2027-02-10', is_past_due: false, is_read_only: true },
            items: [{ ...item, status: 'diterima', status_label: 'Diterima', is_locked: true, can_upload: false }],
            folder: { ...bendahara, can: none },
            files: [{ ...file, can: { tidy: false, delete: false } }],
        });

        expect(screen.getByText('Permintaan ini sudah ditutup dan hanya bisa dibaca.')).toBeTruthy();
        expect(screen.getByText('Dokumen sudah diterima SPI dan tidak bisa diganti.')).toBeTruthy();
        expect(screen.queryByRole('button', { name: /Unggah|Folder baru|Tindakan untuk/ })).toBeNull();
    });

    it('dokumen yang diterima bisa dibuka lagi, dengan tenggat perbaikan hanya bila tenggat sudah lewat', () => {
        const accepted = { ...item, status: 'diterima', status_label: 'Diterima', is_locked: true, can_upload: false, can_reopen: true };
        const batch = { id: 1, name: 'Pemeriksaan kas', description: null, due_date: '2027-01-10', is_past_due: true, is_read_only: false };
        renderRoom({ items: [accepted], batch });

        fireEvent.click(screen.getByRole('button', { name: 'Buka lagi Laporan kas' }));
        expect(screen.getByLabelText(/Alasan/).closest('form').dataset.action).toBe('post /permintaan-dokumen/1/ruang/3/dokumen/9/buka-lagi');
        expect(screen.getByLabelText(/Tenggat perbaikan/)).toBeTruthy();

        cleanup();
        renderRoom({ items: [accepted] });
        fireEvent.click(screen.getByRole('button', { name: 'Buka lagi Laporan kas' }));
        expect(screen.queryByLabelText(/Tenggat perbaikan/)).toBeNull();
    });

    it('tandai unit selesai hanya tampil bagi yang berhak dan meminta konfirmasi', () => {
        renderRoom();
        expect(screen.queryByRole('button', { name: 'Tandai unit selesai' })).toBeNull();
        cleanup();

        renderRoom({ room: { id: 3, unit: 'SMP YPVDP', status: 'terbuka', status_label: 'Terbuka', can_complete: true } });
        fireEvent.click(screen.getByRole('button', { name: 'Tandai unit selesai' }));
        expect(screen.getByRole('button', { name: 'Ya, tandai selesai', hidden: true }).closest('form').dataset.action).toBe('post /permintaan-dokumen/1/ruang/3/selesai');
    });

    it('tenggat dan tenggat perbaikan tampil sebagai tanggal Indonesia, dan ruang yang selesai tidak ditandai lewat', () => {
        const batch = { id: 1, name: 'Pemeriksaan kas', description: null, due_date: '2026-12-30', is_past_due: true, is_read_only: false };
        const { container } = renderRoom({ batch, items: [{ ...item, correction_due_date: '2027-01-08' }] });

        expect(container.textContent).toContain('Tenggat 30 Des 2026 pukul 23.59 WITA (sudah lewat)');
        expect(container.textContent).toContain('Tenggat perbaikan 8 Jan 2027');

        cleanup();
        renderRoom({ batch, room: { id: 3, unit: 'SMP YPVDP', status: 'selesai', status_label: 'Selesai' } });
        expect(screen.queryByText('(sudah lewat)')).toBeNull();
    });

    it('berkas yang isinya tidak boleh dibuka hanya tampil namanya', () => {
        renderRoom({ files: [{ ...file, name: 'Rekap.xlsx', url: null }] });

        expect(screen.getByText('Rekap.xlsx')).toBeTruthy();
        expect(screen.queryByRole('link', { name: 'Rekap.xlsx' })).toBeNull();
    });
});
