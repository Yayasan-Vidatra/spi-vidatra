const tones = {
    bahaya: 'bg-bahaya-latar text-bahaya',
    peringatan: 'bg-peringatan-latar text-peringatan',
    sukses: 'bg-sukses-latar text-sukses',
    info: 'bg-aksen-tint text-aksen-tua',
    netral: 'bg-netral-latar text-netral',
};

/**
 * Pesan di dalam kartu atau di atas halaman. Bahaya diumumkan sebagai alert, yang lain sebagai status.
 */
export default function Alert({ tone = 'bahaya', className = '', children, role }) {
    return (
        <div role={role ?? (tone === 'bahaya' ? 'alert' : 'status')} className={`rounded-kontrol px-3 py-2.5 text-ket leading-normal ${tones[tone]} ${className}`}>
            {children}
        </div>
    );
}
