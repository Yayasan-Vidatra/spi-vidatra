import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';

const statusText = {
    antre: 'Menunggu giliran',
    mengunggah: 'Mengunggah',
    selesai: 'Terunggah, menunggu pindai antivirus',
    gagal: 'Gagal',
};

function extensionOf(name) {
    const dot = name.lastIndexOf('.');

    return dot === -1 ? '' : name.slice(dot + 1).toLowerCase();
}

/**
 * Satu permintaan per berkas, berurutan: tiap berkas punya progres dan pesan galatnya sendiri, dan
 * satu berkas yang ditolak tidak menggagalkan yang lain. Server tetap memeriksa ulang jenis dan ukuran.
 */
function uploadOne(url, file, onProgress) {
    return new Promise((resolve) => {
        let result = null;

        router.post(
            url,
            { files: [file] },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onProgress: (progress) => onProgress(progress?.percentage ?? 0),
                onSuccess: () => {
                    result = { ok: true };
                },
                onError: (errors) => {
                    result = { ok: false, error: Object.values(errors)[0] ?? 'Berkas ditolak.' };
                },
                onFinish: () => resolve(result ?? { ok: false, error: 'Unggahan terputus. Coba lagi.' }),
            },
        );
    });
}

/**
 * Satu pesan untuk seluruh unggahan. Dibuat di sini, bukan di server, karena server hanya menerima satu berkas per permintaan.
 */
function flashSummary(total, failed) {
    const uploaded = total - failed;

    router.flash(() => ({
        ...(uploaded > 0 && { success: `${uploaded} berkas diunggah. Berkas bisa dibuka setelah lolos pemindaian antivirus.` }),
        ...(failed > 0 && { warning: `${failed} berkas gagal diunggah. Alasannya ada di daftar unggahan.` }),
    }));
}

/**
 * Area unggah di bawah daftar berkas. `inputId` memberi id pada pemilih berkas agar tombol di luar area ini bisa membukanya;
 * begitu unggahan mulai, areanya digulir ke layar supaya progresnya terlihat.
 */
export default function Dropzone({ uploadUrl, rules, inputId }) {
    const [items, setItems] = useState([]);
    const [isDragging, setIsDragging] = useState(false);
    const [isUploading, setIsUploading] = useState(false);
    const inputRef = useRef(null);
    const areaRef = useRef(null);

    const updateItem = (key, changes) => setItems((current) => current.map((item) => (item.key === key ? { ...item, ...changes } : item)));

    const precheck = (file) => {
        if (!rules.allowed_extensions.includes(extensionOf(file.name))) {
            return `Jenis berkas tidak diizinkan. Gunakan ${rules.allowed_extensions.map((ext) => ext.toUpperCase()).join(', ')}.`;
        }

        if (file.size > rules.max_size_mb * 1024 * 1024) {
            return `Ukuran melebihi batas ${rules.max_size_mb} MB.`;
        }

        return null;
    };

    const addFiles = async (fileList) => {
        const files = Array.from(fileList);

        if (files.length === 0 || isUploading) {
            return;
        }

        const batch = files.map((file, index) => {
            const error = index < rules.max_files ? precheck(file) : `Melebihi batas ${rules.max_files} berkas sekaligus. Unggah lagi setelah ini.`;

            return { key: `${Date.now()}-${index}-${file.name}`, file, name: file.name, status: error ? 'gagal' : 'antre', progress: 0, error };
        });

        setItems(batch);
        setIsUploading(true);
        areaRef.current?.scrollIntoView?.({ block: 'nearest' });
        let failed = batch.filter((entry) => entry.status === 'gagal').length;

        for (const item of batch.filter((entry) => entry.status === 'antre')) {
            updateItem(item.key, { status: 'mengunggah' });

            const result = await uploadOne(uploadUrl, item.file, (progress) => updateItem(item.key, { progress }));

            failed += result.ok ? 0 : 1;
            updateItem(item.key, result.ok ? { status: 'selesai', progress: 100 } : { status: 'gagal', error: result.error });
        }

        setIsUploading(false);
        flashSummary(batch.length, failed);

        if (inputRef.current) {
            inputRef.current.value = '';
        }
    };

    return (
        <div ref={areaRef} className="flex flex-col gap-3">
            <div
                onDragOver={(event) => {
                    event.preventDefault();
                    setIsDragging(true);
                }}
                onDragLeave={() => setIsDragging(false)}
                onDrop={(event) => {
                    event.preventDefault();
                    setIsDragging(false);
                    addFiles(event.dataTransfer.files);
                }}
                className={`flex flex-col items-center gap-1.5 rounded-kartu border-2 border-dashed px-4 py-5 text-center ${
                    isDragging ? 'border-aksen bg-aksen-tint' : 'border-garis-putus bg-permukaan-redup'
                }`}
            >
                <span className="text-isi">
                    <span className="pointer-coarse:hidden">Tarik dan lepas berkas ke sini, atau </span>
                    <label className="cursor-pointer font-semibold text-aksen-tua underline hover:text-aksen-gelap has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-aksen">
                        Pilih berkas
                        <input
                            ref={inputRef}
                            id={inputId}
                            type="file"
                            multiple
                            className="sr-only"
                            disabled={isUploading}
                            accept={rules.allowed_extensions.map((ext) => `.${ext}`).join(',')}
                            onChange={(event) => addFiles(event.target.files)}
                        />
                    </label>
                </span>
                <span className="text-ket leading-normal text-teks-3">
                    {rules.allowed_extensions.map((ext) => ext.toUpperCase()).join(', ')} · maks. {rules.max_size_mb} MB per berkas · maks.{' '}
                    {rules.max_files} berkas sekaligus. Nama yang sama di folder ini menjadi versi baru.
                </span>
            </div>

            {items.length > 0 && (
                <ul className="divide-y divide-garis-dalam rounded-kontrol border border-garis text-isi">
                    {items.map((item) => (
                        <li key={item.key} className="flex flex-col gap-1.5 px-3 py-2.5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="font-medium break-all">{item.name}</span>
                                <span className={item.status === 'gagal' ? 'text-bahaya' : 'text-teks-2'}>
                                    {statusText[item.status]}
                                    {item.status === 'mengunggah' && ` ${item.progress}%`}
                                </span>
                            </div>
                            {item.status === 'mengunggah' && (
                                <div className="h-1.5 overflow-hidden rounded-full bg-garis">
                                    <div className="h-full bg-aksen" style={{ width: `${item.progress}%` }} />
                                </div>
                            )}
                            {item.error && <p className="text-bahaya">{item.error}</p>}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
