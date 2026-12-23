import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import Dropzone from '../../../resources/js/components/Dropzone';

const { router } = vi.hoisted(() => ({ router: { post: vi.fn(), flash: vi.fn() } }));
vi.mock('@inertiajs/react', () => ({ router }));

const upload = (...names) => {
    render(<Dropzone uploadUrl="/folder/5/berkas" rules={{ allowed_extensions: ['pdf'], max_size_mb: 50, max_files: 3 }} />);
    fireEvent.change(screen.getByLabelText('Pilih berkas'), { target: { files: names.map((name) => new File(['isi'], name)) } });
};
const summary = async () => {
    await waitFor(() => expect(router.flash).toHaveBeenCalledTimes(1));

    return router.flash.mock.calls[0][0]({ success: 'Pesan lama.' });
};

describe('Dropzone', () => {
    beforeEach(() => {
        router.flash.mockReset();
        router.post.mockReset();
        router.post.mockImplementation((url, { files }, { onSuccess, onError, onFinish }) => {
            if (files[0].name.startsWith('ditolak')) {
                onError({ files: 'Isi berkas tidak sesuai.' });
            } else if (!files[0].name.startsWith('putus')) {
                onSuccess();
            }

            onFinish();
        });
    });
    afterEach(cleanup);

    it('menyebut jumlah seluruh berkas yang berhasil dalam satu pesan', async () => {
        upload('Nota 1.pdf', 'Nota 2.pdf');

        expect(await summary()).toEqual({ success: '2 berkas diunggah. Berkas bisa dibuka setelah lolos pemindaian antivirus.' });
        expect(router.post).toHaveBeenCalledTimes(2);
    });

    it('menghitung berkas yang ditolak browser, ditolak server, dan terputus sebagai gagal', async () => {
        upload('Nota.pdf', 'jahat.exe', 'ditolak.pdf');

        expect(await summary()).toEqual({
            success: '1 berkas diunggah. Berkas bisa dibuka setelah lolos pemindaian antivirus.',
            warning: '2 berkas gagal diunggah. Alasannya ada di daftar unggahan.',
        });
        expect(screen.getByText('Isi berkas tidak sesuai.')).toBeTruthy();

        cleanup();
        router.flash.mockClear();
        upload('putus.pdf');

        expect(await summary()).toEqual({ warning: '1 berkas gagal diunggah. Alasannya ada di daftar unggahan.' });
    });

    it('berkas di atas batas jumlah tampil sebagai gagal, tidak hilang diam-diam', async () => {
        upload('1.pdf', '2.pdf', '3.pdf', '4.pdf');

        expect(await summary()).toMatchObject({ warning: '1 berkas gagal diunggah. Alasannya ada di daftar unggahan.' });
        expect(router.post).toHaveBeenCalledTimes(3);
        expect(screen.getByText('Melebihi batas 3 berkas sekaligus. Unggah lagi setelah ini.')).toBeTruthy();
    });
});
