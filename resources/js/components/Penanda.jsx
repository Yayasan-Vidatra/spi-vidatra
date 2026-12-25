const unitColors = {
    SD: 'bg-unit-sd',
    SMP: 'bg-unit-smp',
    SMA: 'bg-unit-sma',
    PH: 'bg-unit-ph',
};

/**
 * Singkatan unit dari namanya: "SMP YPVDP" menjadi SMP, "Pelaksana Harian (Yayasan)" menjadi PH.
 */
export function unitCodeOf(name) {
    const words = name.replace(/\(.*?\)/g, '').trim().split(/\s+/);

    return /^[A-Z]{2,4}$/.test(words[0]) ? words[0] : words.map((word) => word[0]).join('').slice(0, 3).toUpperCase();
}

/**
 * Penanda unit berwarna. Pembaca layar mendapat nama lengkapnya, kecuali `hias`, saat nama itu sudah tertulis di sampingnya.
 */
export function UnitBadge({ unit, besar = false, hias = false }) {
    const code = unitCodeOf(unit);
    const box = besar ? 'size-11 rounded-kontrol text-ket' : 'h-[22px] rounded-md px-2 text-[11px]';

    return (
        <span title={unit} className={`inline-flex shrink-0 items-center justify-center font-extrabold text-white ${box} ${unitColors[code] ?? 'bg-unit-lain'}`}>
            <span aria-hidden="true">{code}</span>
            {!hias && <span className="sr-only">{unit}</span>}
        </span>
    );
}

export function FolderIkon({ size = 24, className = '' }) {
    return (
        <svg aria-hidden="true" width={size} height={size} viewBox="0 0 24 24" fill="currentColor" className={`shrink-0 text-folder ${className}`}>
            <path d="M3 7a2 2 0 0 1 2-2h4.2a2 2 0 0 1 1.4.6L12 7h7a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
        </svg>
    );
}

const fileTypes = [
    { label: 'PDF', color: 'bg-berkas-pdf', extensions: ['pdf'] },
    { label: 'XLS', color: 'bg-berkas-sheet', extensions: ['xls', 'xlsx', 'csv', 'ods'] },
    { label: 'DOC', color: 'bg-berkas-doc', extensions: ['doc', 'docx', 'odt'] },
    { label: 'IMG', color: 'bg-berkas-gambar', extensions: ['jpg', 'jpeg', 'png', 'webp', 'gif'] },
    { label: 'PPT', color: 'bg-unit-sd', extensions: ['ppt', 'pptx'] },
];

const fileTileSizes = {
    kecil: 'h-9 w-8 rounded-md text-[10px]',
    sedang: 'h-[42px] w-[38px] rounded-lembar text-[11px]',
    besar: 'h-24 w-20 rounded-kontrol text-judul',
};

/**
 * Kotak jenis berkas. `name` boleh nama berkas atau ekstensinya saja; selalu hiasan karena namanya tertulis di sampingnya.
 */
export function FileTile({ name, size = 'sedang' }) {
    const extension = (name ?? '').split('.').pop().toLowerCase();
    const type = fileTypes.find((entry) => entry.extensions.includes(extension)) ?? { label: extension.length > 0 && extension.length <= 4 ? extension.toUpperCase() : 'FILE', color: 'bg-berkas-lain' };

    return (
        <span aria-hidden="true" className={`flex shrink-0 items-center justify-center font-extrabold text-white ${fileTileSizes[size]} ${type.color}`}>
            {type.label}
        </span>
    );
}
