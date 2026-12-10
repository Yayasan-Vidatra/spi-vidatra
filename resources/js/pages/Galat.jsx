import { Head, Link } from '@inertiajs/react';
import PublicLayout from '../layouts/PublicLayout';

/**
 * Halaman galat (Langkah 6a): judul dan keterangan dari server (ErrorPages), tanpa detail teknis. Tidak memakai props
 * bersama, karena galat 404 dari router terjadi sebelum middleware Inertia berjalan.
 */
export default function Galat({ status, title, description }) {
    return (
        <PublicLayout>
            <Head title={title} />
            <p className="text-sm text-gray-500">Galat {status}</p>
            <h1 className="mt-1 text-2xl font-semibold">{title}</h1>
            <p className="mt-2 max-w-2xl text-gray-700">{description}</p>
            <div className="mt-6 flex gap-3">
                {status === 419 ? (
                    <>
                        <button
                            type="button"
                            onClick={() => window.location.reload()}
                            className="rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white"
                        >
                            Muat ulang
                        </button>
                        <a href="/login" className="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium">
                            Masuk lagi
                        </a>
                    </>
                ) : (
                    status !== 503 && (
                        <Link href="/" className="rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white">
                            Kembali ke beranda
                        </Link>
                    )
                )}
            </div>
        </PublicLayout>
    );
}
