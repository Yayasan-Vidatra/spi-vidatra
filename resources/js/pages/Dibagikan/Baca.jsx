import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import ClassificationBadge from '../../components/ClassificationBadge';
import AppLayout from '../../layouts/AppLayout';

const blockEvent = (event) => event.preventDefault();

/**
 * Mode baca saja (US-21, KF-11): setiap halaman berupa gambar ber-watermark nama, surel, dan waktu baca. Tidak ada
 * tombol unduh atau cetak; saat dicetak, isi disembunyikan. Tangkapan layar tidak bisa dicegah sepenuhnya, tetapi
 * watermark membuat sumbernya bisa ditelusuri.
 */
export default function Baca({ file, pageUrls, unavailable, downloadUrl }) {
    const [hasFailedPage, setHasFailedPage] = useState(false);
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
                Versi {file.version_number} · Mode baca saja. Setiap halaman diberi watermark nama, surel, dan waktu Anda membaca, dan setiap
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
                        <img
                            key={url}
                            src={url}
                            alt={`Halaman ${index + 1} dari ${pageUrls.length}`}
                            loading="lazy"
                            draggable={false}
                            onError={() => setHasFailedPage(true)}
                            className="mx-auto w-full max-w-3xl rounded-md border bg-white shadow-sm"
                        />
                    ))}
                </div>
            )}
        </AppLayout>
    );
}
