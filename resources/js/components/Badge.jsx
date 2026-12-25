const tones = {
    sukses: 'bg-sukses-latar text-sukses',
    peringatan: 'bg-peringatan-latar text-peringatan',
    bahaya: 'bg-bahaya-latar text-bahaya',
    netral: 'bg-netral-latar text-netral',
    aksen: 'bg-aksen-tint text-aksen-tua',
};

/**
 * Chip status. `md` untuk status baris dan judul (13px), `sm` untuk label kecil seperti label berkas (12px).
 */
export default function Badge({ tone = 'netral', size = 'sm', title, className = '', children }) {
    const box = size === 'md' ? 'px-2.5 py-[3px] text-ket' : 'px-2 py-0.5 text-chip';

    return (
        <span title={title} className={`inline-flex w-fit shrink-0 items-center whitespace-nowrap rounded-full font-semibold ${box} ${tones[tone] ?? tones.netral} ${className}`}>
            {children}
        </span>
    );
}
