import { Head, Link } from '@inertiajs/react';
import { buttonClass } from '../components/Button';
import Ikon from '../components/Ikon';
import SimpleLayout, { SimpleCard } from '../layouts/SimpleLayout';

/**
 * Halaman galat (Langkah 6a): judul dan keterangan dari server (ErrorPages), tanpa detail teknis. Tidak memakai props
 * bersama, karena galat 404 dari router terjadi sebelum middleware Inertia berjalan.
 */
export default function Galat({ status, title, description, activeRole }) {
    return (
        <SimpleLayout>
            <Head title={title} />
            <SimpleCard icon={<Ikon name="peringatan" size={24} />} eyebrow={`Galat ${status}`} title={title} description={description}>
                {activeRole && (
                    <p className="text-isi leading-normal text-teks-2">
                        Anda sedang bekerja sebagai {activeRole}. Bila halaman ini untuk peran Anda yang lain,{' '}
                        <Link href="/keamanan/pilih-peran" className="tautan font-medium">
                            ganti peran
                        </Link>
                        .
                    </p>
                )}
                {status === 419 ? (
                    <div className="flex flex-wrap gap-2">
                        <button type="button" onClick={() => window.location.reload()} className={buttonClass({ className: 'flex-1' })}>
                            Muat ulang
                        </button>
                        <a href="/login" className={buttonClass({ variant: 'secondary', className: 'flex-1' })}>
                            Masuk lagi
                        </a>
                    </div>
                ) : (
                    status !== 503 && (
                        <Link href="/" className={buttonClass()}>
                            Kembali ke beranda
                        </Link>
                    )
                )}
            </SimpleCard>
        </SimpleLayout>
    );
}
