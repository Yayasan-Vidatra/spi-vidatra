/**
 * Kartu: latar putih, garis, radius 12px, tanpa bayangan. `padded` memberi padding 20px 24px (16px di HP) dan jarak
 * antarisi; tanpa `padded`, isi seperti CardHeader dan DataTable mengatur paddingnya sendiri.
 */
export default function Card({ as: Tag = 'section', padded = false, className = '', children, ...props }) {
    const padding = padded ? 'flex flex-col gap-4 px-6 py-5 max-md:p-4' : '';

    return (
        <Tag className={`min-w-0 rounded-kartu border border-garis bg-permukaan ${padding} ${className}`} {...props}>
            {children}
        </Tag>
    );
}

/**
 * Judul kartu (17px) dengan aksi di kanan. Di dalam kartu `padded`, pakai `inset` agar padding tidak dobel.
 */
export function CardHeader({ title, badge, actions, as: Heading = 'h2', inset = false, id, className = '' }) {
    return (
        <div className={`flex flex-wrap items-center justify-between gap-3 ${inset ? '' : 'px-6 py-5 max-md:p-4'} ${className}`}>
            <div className="flex min-w-0 flex-wrap items-center gap-2.5">
                <Heading id={id} className="text-judul font-semibold break-words">
                    {title}
                </Heading>
                {badge}
            </div>
            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}

/**
 * Baris pasangan label dan nilai di kartu ringkasan, seperti "Dibagikan oleh · adminyayasan2".
 */
export function InfoRow({ label, children, className = '' }) {
    return (
        <div className={`flex justify-between gap-3 text-isi ${className}`}>
            <span className="text-teks-3">{label}</span>
            <span className="min-w-0 text-right break-words">{children}</span>
        </div>
    );
}

/**
 * Panel formulir sebaris di dalam kartu (catat, ubah, konfirmasi): latar redup, garis, radius 8px.
 */
export function FormPanel({ as: Tag = 'div', tone, className = '', children, ...props }) {
    const toneClass = tone === 'bahaya' ? 'border-bahaya-garis bg-bahaya-latar' : 'border-garis bg-permukaan-redup';

    return (
        <Tag className={`flex flex-col gap-3 rounded-kontrol border p-4 max-md:p-3 ${toneClass} ${className}`} {...props}>
            {children}
        </Tag>
    );
}
