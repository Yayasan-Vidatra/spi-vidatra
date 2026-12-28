import { useForm } from '@inertiajs/react';
import Alert from './Alert';
import Button, { buttonClass } from './Button';
import Ikon from './Ikon';

/**
 * Unggah satu dokumen yang diminta (US-43): pilih berkas, atau potret dokumen kertasnya di HP bila gambar diterima, lalu
 * kirim. Berkasnya baru terkirim setelah tombol kirim ditekan, jadi salah pilih masih bisa diganti.
 */
export default function ItemUpload({ url, item, maxSizeMb }) {
    const form = useForm({ file: null });
    const acceptsPhoto = /\.(jpe?g|png)\b/i.test(item.accept);
    const submitLabel = item.status === 'perlu_perbaikan' ? 'Kirim perbaikan' : item.file ? 'Unggah versi baru' : 'Unggah';
    const choose = (event) => {
        const [file] = event.target.files;
        event.target.value = '';

        if (file) {
            form.clearErrors();
            form.setData('file', file);
        }
    };
    const submit = (event) => {
        event.preventDefault();
        form.post(url, { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
    };
    const picker = (label, icon, variant, props) => (
        <label className={buttonClass({ variant, className: 'max-md:h-12 max-md:flex-1 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-aksen' })}>
            <Ikon name={icon} />
            {label}
            <input type="file" className="sr-only" disabled={form.processing} onChange={choose} {...props} />
        </label>
    );

    return (
        <form onSubmit={submit} className="flex flex-col gap-2.5">
            {form.data.file ? (
                <div className="flex flex-wrap items-center gap-2.5">
                    <span className="min-w-0 text-isi font-semibold [overflow-wrap:anywhere] max-md:w-full">{form.data.file.name}</span>
                    <Button type="submit" className="max-md:h-12 max-md:flex-1" disabled={form.processing}>
                        {form.processing ? `Mengirim ${form.progress?.percentage ?? 0}%` : submitLabel}
                    </Button>
                    {!form.processing && (
                        <Button variant="secondary" className="max-md:h-12" onClick={() => form.reset()}>
                            Ganti
                        </Button>
                    )}
                </div>
            ) : (
                <div className="flex flex-wrap items-center gap-2.5">
                    {picker(item.file ? 'Pilih versi baru' : 'Pilih berkas', 'unggah', 'primary', { accept: item.accept, 'aria-label': `Berkas untuk ${item.name}` })}
                    {acceptsPhoto && <span className="contents pointer-fine:hidden">{picker('Foto dokumen', 'kamera', 'tint', { accept: 'image/*', capture: 'environment', 'aria-label': `Foto dokumen untuk ${item.name}` })}</span>}
                </div>
            )}
            <p className="text-ket text-teks-3">
                {item.formats.join(', ')} · Maksimal {maxSizeMb} MB
            </p>
            {form.errors.file && <Alert>{form.errors.file}</Alert>}
        </form>
    );
}
