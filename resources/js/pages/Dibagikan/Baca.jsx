import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import ClassificationBadge from '../../components/ClassificationBadge';
import AppLayout from '../../layouts/AppLayout';

const blockEvent = (event) => event.preventDefault();

const A4_ASPECT_RATIO = '1 / 1.414';

/**
 * Satu halaman yang baru diminta ke server saat mendekati layar, karena setiap halaman dirender Ghostscript. Kotak
 * halaman memesan tinggi sesuai rasio halaman (A4 sampai halaman pertama termuat) selama gambar belum selesai dimuat,
 * agar halaman berikutnya tidak naik ke area observer dan ikut diminta sekaligus.
 */
function LazyPage({ url, number, total, aspectRatio, onLoad, onError }) {
    const pageRef = useRef(null);
    const [isNearViewport, setIsNearViewport] = useState(false);
    const [isLoaded, setIsLoaded] = useState(false);

    useEffect(() => {
        if (isNearViewport) {
            return undefined;
        }

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    setIsNearViewport(true);
                }
            },
            { rootMargin: '600px 0px' },
        );
        observer.observe(pageRef.current);

        return () => observer.disconnect();
    }, [isNearViewport]);

    const handleLoad = (event) => {
        setIsLoaded(true);
        onLoad(event.currentTarget);
    };

    return (
        <figure ref={pageRef} className="mx-auto w-full max-w-3xl">
            <div
                className="relative w-full overflow-hidden rounded-md border bg-gray-100 shadow-sm"
                style={isLoaded ? undefined : { aspectRatio }}
            >
                {!isLoaded && <span className="absolute inset-0 flex items-center justify-center text-sm text-gray-400">Halaman {number}</span>}
                {isNearViewport && (
                    <img
                        src={url}
                        alt={`Halaman ${number} dari ${total}`}
                        draggable={false}
                        onLoad={handleLoad}
                        onError={onError}
                        className={isLoaded ? 'block w-full' : 'absolute inset-0 h-full w-full opacity-0'}
                    />
                )}
            </div>
            <figcaption className="mt-1 text-center text-xs text-gray-500">
                Halaman {number} dari {total}
            </figcaption>
        </figure>
    );
}

/**
 * Mode baca saja (US-21, KF-11): setiap halaman berupa gambar ber-watermark nama, surel, dan waktu baca. Tidak ada
 * tombol unduh atau cetak; saat dicetak, isi disembunyikan. Tangkapan layar tidak bisa dicegah sepenuhnya, tetapi
 * watermark membuat sumbernya bisa ditelusuri.
 */
export default function Baca({ file, pageUrls, unavailable, downloadUrl }) {
    const [hasFailedPage, setHasFailedPage] = useState(false);
    // Halaman PDF biasanya seukuran; rasio halaman pertama yang termuat dipakai untuk placeholder berikutnya.
    const [aspectRatio, setAspectRatio] = useState(A4_ASPECT_RATIO);
    const rememberAspectRatio = (image) =>
        setAspectRatio((current) => (current === A4_ASPECT_RATIO ? `${image.naturalWidth} / ${image.naturalHeight}` : current));
    const reloadPages = () => router.reload({ only: ['pageUrls'], onSuccess: () => setHasFailedPage(false) });

    return (
        <AppLayout>
            <Head title={file.name} />
            <Link href="/dibagikan" className="text-sm text-gray-600 underline print:hidden">
                Kembali ke Dibagikan kepada Saya
            </Link>

            <div className="mt-4 flex flex-wrap items-center gap-2 print:hidden">
                <h1 className="break-all text-2xl font-semibold">{file.name}</h1>
                <ClassificationBadge value={file.classification} label={file.classification_label} />
            </div>
            <p className="mt-1 text-sm text-gray-600 print:hidden">
                Versi {file.version_number}
                {pageUrls.length > 0 && ` · ${pageUrls.length} halaman`} · Mode baca saja. Setiap halaman diberi watermark nama, surel, dan waktu Anda membaca, dan setiap
                pembacaan tercatat.
                {downloadUrl && (
                    <>
                        {' '}
                        <a href={downloadUrl} className="font-medium underline">
                            Unduh (diizinkan pembagi)
                        </a>
                    </>
                )}
            </p>

            <p className="mt-6 hidden text-sm print:block">Laporan ini hanya bisa dibaca di aplikasi; mencetak tidak diizinkan.</p>

            {hasFailedPage && (
                <p role="status" className="mt-6 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 print:hidden">
                    Sebagian halaman tidak tampil karena tautannya hanya berlaku 5 menit.{' '}
                    <button type="button" onClick={reloadPages} className="font-medium underline">
                        Muat ulang halaman
                    </button>
                </p>
            )}

            {unavailable ? (
                <p role="alert" className="mt-6 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    {unavailable}
                </p>
            ) : (
                <div className="mt-6 space-y-4 select-none print:hidden" onContextMenu={blockEvent} onDragStart={blockEvent}>
                    {pageUrls.map((url, index) => (
                        <LazyPage
                            key={url}
                            url={url}
                            number={index + 1}
                            total={pageUrls.length}
                            aspectRatio={aspectRatio}
                            onLoad={rememberAspectRatio}
                            onError={() => setHasFailedPage(true)}
                        />
                    ))}
                </div>
            )}
        </AppLayout>
    );
}
