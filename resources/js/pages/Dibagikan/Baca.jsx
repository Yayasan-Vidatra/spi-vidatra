import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Alert from '../../components/Alert';
import { CardHeader, InfoRow } from '../../components/Card';
import ClassificationBadge from '../../components/ClassificationBadge';
import Ikon from '../../components/Ikon';
import PageHeader from '../../components/PageHeader';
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
        <figure ref={pageRef} className="w-full max-w-[760px]">
            <div
                className={`relative w-full overflow-hidden rounded-lembar border ${isLoaded ? 'border-garis bg-permukaan' : 'border-dashed border-garis-kontrol bg-netral-latar'}`}
                style={isLoaded ? undefined : { aspectRatio }}
            >
                {!isLoaded && <span className="absolute inset-0 flex items-center justify-center text-isi text-teks-3">Halaman {number}</span>}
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
            <figcaption className="mt-1.5 text-center text-ket text-teks-3">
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
        <AppLayout rapat>
            <Head title={file.name} />
            <div className="print:hidden">
                <PageHeader
                    back={{ href: '/dibagikan', label: 'Kembali ke Dibagikan kepada Saya' }}
                    title={<span className="break-all">{file.name}</span>}
                    badge={<ClassificationBadge value={file.classification} label={file.classification_label} />}
                />
            </div>

            <p className="hidden text-isi print:block">Laporan ini hanya bisa dibaca di aplikasi; mencetak tidak diizinkan.</p>

            <div className="flex flex-wrap-reverse items-start gap-6 print:hidden">
                <section aria-label="Halaman dokumen" className="flex min-w-0 flex-[999_1_560px] flex-col items-center gap-4">
                    <div className="flex w-full max-w-[760px] flex-wrap items-center justify-between gap-2 text-isi text-teks-2">
                        <span>{pageUrls.length > 0 ? `${pageUrls.length} halaman` : `Versi ${file.version_number}`}</span>
                        <span className="flex items-center gap-1.5">
                            <Ikon name="mata" size={14} />
                            Mode baca saja
                        </span>
                    </div>

                    {hasFailedPage && (
                        <Alert tone="peringatan" className="w-full max-w-[760px] text-isi">
                            Sebagian halaman tidak tampil karena tautannya hanya berlaku 5 menit.{' '}
                            <button type="button" onClick={reloadPages} className="cursor-pointer font-medium underline">
                                Muat ulang halaman
                            </button>
                        </Alert>
                    )}

                    {unavailable ? (
                        <Alert tone="peringatan" role="alert" className="w-full max-w-[760px] text-isi">
                            {unavailable}
                        </Alert>
                    ) : (
                        <div className="flex w-full flex-col items-center gap-4 select-none" onContextMenu={blockEvent} onDragStart={blockEvent}>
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
                </section>

                <aside className="flex min-w-0 flex-[1_1_280px] flex-col gap-3.5 rounded-kartu border border-garis bg-permukaan px-6 py-5 text-isi max-md:p-4">
                    <CardHeader inset title="Tentang akses ini" />
                    <InfoRow label="Versi">
                        {file.version_number}
                        {pageUrls.length > 0 && ` · ${pageUrls.length} halaman`}
                    </InfoRow>
                    <InfoRow label="Hak">{downloadUrl ? 'Baca dan unduh' : 'Baca'}</InfoRow>
                    <p className="border-t border-garis-dalam pt-3.5 text-ket leading-normal text-teks-2">
                        Mode baca saja. Setiap halaman diberi watermark nama, surel, dan waktu Anda membaca, dan setiap pembacaan tercatat.
                    </p>
                    {downloadUrl && (
                        <a href={downloadUrl} className="tautan self-start font-medium">
                            Unduh (diizinkan pembagi)
                        </a>
                    )}
                </aside>
            </div>
        </AppLayout>
    );
}
