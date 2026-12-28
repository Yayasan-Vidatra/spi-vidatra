import { Link } from '@inertiajs/react';

/**
 * Kepala halaman: jejak atau tautan kembali, judul H1 (28px, 23px di HP), chip di samping judul, subjudul, dan aksi
 * di kanan. Di bawah 768px aksinya berbagi satu baris selebar layar.
 */
export default function PageHeader({ title, description, badge, actions, breadcrumb, back }) {
    return (
        <div className="flex flex-col gap-1.5">
            {breadcrumb && (
                <nav aria-label="Jejak" className="text-isi font-medium break-words text-teks-3">
                    {breadcrumb.map((item, index) => (
                        <span key={index}>
                            {index > 0 && (
                                <span aria-hidden="true" className="px-1.5">
                                    ›
                                </span>
                            )}
                            {item.href ? (
                                <Link href={item.href} className="tautan">
                                    {item.label}
                                </Link>
                            ) : (
                                item.label
                            )}
                        </span>
                    ))}
                </nav>
            )}
            {back && (
                <Link href={back.href} className="tautan flex min-h-8 items-center self-start text-isi font-medium">
                    ← {back.label}
                </Link>
            )}
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-1.5">
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-h1 leading-tight font-extrabold tracking-judul break-words max-md:text-h1-hp">{title}</h1>
                        {badge}
                    </div>
                    {description && <div className="max-w-[760px] text-isi leading-normal text-teks-2">{description}</div>}
                </div>
                {actions && <div className="flex flex-wrap items-center gap-2 max-md:w-full max-md:*:flex-auto">{actions}</div>}
            </div>
        </div>
    );
}
