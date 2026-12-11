import Ikon from './Ikon';

const control = 'w-full rounded-kontrol border border-garis-kontrol bg-permukaan font-normal text-teks disabled:bg-netral-latar disabled:text-teks-3';

/**
 * Label, keterangan, dan galat satu kolom. `kecil` untuk baris filter (label 13px).
 */
export default function Field({ label, hint, error, kecil = false, className = '', children, as: Tag = 'label' }) {
    return (
        <Tag className={`flex min-w-0 flex-col gap-1.5 font-medium ${kecil ? 'text-ket text-netral' : 'text-isi'} ${className}`}>
            {label && <span>{label}</span>}
            {hint && <span className="text-ket font-normal text-teks-3">{hint}</span>}
            {children}
            {error && <span className="text-ket font-normal text-bahaya">{error}</span>}
        </Tag>
    );
}

const kodeSizes = {
    besar: 'h-[52px] px-3.5 text-center text-kode tracking-[0.35em]',
    sedang: 'h-12 px-3.5 text-status tracking-[0.3em]',
};

/**
 * `kode` untuk kode autentikator: "besar" (52px, tengah) di halaman verifikasi, "sedang" (48px) di form keputusan.
 */
export function Input({ kode, className = '', ...props }) {
    const size = kode ? kodeSizes[kode] : 'h-kontrol px-3.5 text-isi';

    return <input className={`${control} ${size} ${className}`} {...props} />;
}

export function Textarea({ className = '', rows = 3, ...props }) {
    return <textarea rows={rows} className={`${control} resize-y px-3.5 py-2.5 text-isi leading-normal ${className}`} {...props} />;
}

/**
 * Select tanpa panah bawaan: padding kiri 14px dan kanan 40px, chevron 16px di kanan 14px.
 */
export function Select({ besar = false, className = '', wrapperClassName = '', children, ...props }) {
    return (
        <div className={`relative min-w-0 ${wrapperClassName}`}>
            <select
                className={`${control} block appearance-none pr-10 pl-3.5 ${besar ? 'h-12 text-isi-besar' : 'h-kontrol text-isi'} ${className}`}
                {...props}
            >
                {children}
            </select>
            <span className="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-teks-2">
                <Ikon name="chevron" />
            </span>
        </div>
    );
}

export function Checkbox({ label, className = '', ...props }) {
    return (
        <label className={`flex items-start gap-2.5 text-isi leading-normal ${className}`}>
            <input type="checkbox" className="mt-0.5 size-4 shrink-0 accent-aksen" {...props} />
            <span>{label}</span>
        </label>
    );
}

export function Radio({ label, className = '', ...props }) {
    return (
        <label className={`flex min-h-8 items-center gap-2 text-isi font-normal ${className}`}>
            <input type="radio" className="size-4 shrink-0 accent-aksen" {...props} />
            {label}
        </label>
    );
}
