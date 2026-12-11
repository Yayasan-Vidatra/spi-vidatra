import Ikon from './Ikon';

/**
 * Keadaan kosong. Sebagai blok halaman: kartu bergaris putus. `inset` untuk di dalam kartu lain (tanpa garis).
 */
export default function EmptyState({ title, description, icon = 'centang', inset = false, children }) {
    return (
        <div
            className={`flex flex-col items-center gap-2 text-center ${
                inset ? 'px-6 py-8 max-md:px-4' : 'rounded-kartu border border-dashed border-garis-kontrol bg-permukaan px-6 py-8'
            }`}
        >
            <span className="text-teks-redup">
                <Ikon name={icon} size={28} />
            </span>
            {title && <span className="font-medium">{title}</span>}
            {description && <span className="text-isi leading-normal text-teks-3">{description}</span>}
            {children}
        </div>
    );
}
