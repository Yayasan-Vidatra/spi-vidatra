import { Link } from '@inertiajs/react';
import { Fragment } from 'react';

const pageButton = 'flex h-10 items-center rounded-kontrol border px-3.5 text-isi';

/**
 * Kaki tabel untuk hasil paginate() Laravel: posisi halaman di kiri, Sebelumnya, nomor halaman (≥768px), dan Berikutnya. Dengan
 * `preserveState`, isian halaman seperti pilihan yang sudah dicentang tetap ada saat halamannya berganti.
 */
export default function Pagination({ paginator, summary, preserveState = false }) {
    if (!paginator || paginator.last_page <= 1) {
        return null;
    }

    const links = paginator.links;
    const previous = links[0];
    const next = links[links.length - 1];
    const pages = links.slice(1, -1);
    const renderLink = (link, label, extra = '') =>
        link.url ? (
            <Link
                href={link.url}
                preserveScroll
                preserveState={preserveState}
                aria-current={link.active ? 'page' : undefined}
                className={`${pageButton} ${extra} ${link.active ? 'border-aksen bg-aksen-tint font-medium text-aksen-tua' : 'border-garis-kontrol bg-permukaan text-teks hover:bg-netral-latar'}`}
            >
                {label}
            </Link>
        ) : (
            <span className={`${pageButton} ${extra} border-garis bg-permukaan text-teks-redup`}>{label}</span>
        );

    return (
        <nav aria-label="Halaman" className="flex flex-wrap items-center justify-between gap-3 border-t border-garis-dalam px-6 py-3.5 text-isi text-teks-2 max-md:px-4">
            <span>{summary ?? `Halaman ${paginator.current_page} dari ${paginator.last_page}`}</span>
            <div className="flex flex-wrap gap-2">
                {renderLink(previous, 'Sebelumnya')}
                {pages.map((link, index) => (
                    <Fragment key={index}>{renderLink(link, link.label, 'max-md:hidden')}</Fragment>
                ))}
                {renderLink(next, 'Berikutnya')}
            </div>
        </nav>
    );
}
