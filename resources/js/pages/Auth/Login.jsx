import { Head, usePage } from '@inertiajs/react';
import Alert from '../../components/Alert';
import Ikon from '../../components/Ikon';
import Logo from '../../components/Logo';
import SimpleLayout from '../../layouts/SimpleLayout';

const features = [
    { icon: 'dokumen', title: 'Penugasan terstruktur', text: 'Folder baku per penugasan dan tenggat sesuai Piagam.' },
    { icon: 'gembok', title: 'Rahasia tetap rahasia', text: 'Enkripsi, persetujuan berbagi, dan baca saja ber-watermark.' },
    { icon: 'perisai', title: 'Jejak yang bisa diuji', text: 'Log audit berantai yang diawasi Dewan Pengawas.' },
];

const notes = [
    'Hanya akun @vidatra.sch.id yang bisa masuk.',
    'Peran tertentu diminta kode autentikator (2FA) setelah masuk.',
    'Belum punya akses? Hubungi Kepala SPI atau Admin IT.',
];

/**
 * Halaman masuk sekaligus landing (prd/mockup/Masuk.dc.html).
 */
export default function Login() {
    const { flash } = usePage();

    return (
        <SimpleLayout lebar headerEnd={<span className="text-isi text-teks-2">Yayasan Vidatra</span>}>
            <Head title="Masuk" />
            <section className="flex min-w-0 flex-[999_1_460px] flex-col gap-7">
                <Logo besar />
                <span className="self-start rounded-full bg-aksen-tint px-3 py-1 text-ket font-medium text-aksen-tua">Satuan Pengawasan Internal</span>
                <h1 className="max-w-[620px] text-hero leading-[1.15] font-semibold tracking-judul max-lg:text-hero-tablet max-md:text-h1">
                    Ruang kerja dokumen audit internal Yayasan Vidatra
                </h1>
                <p className="max-w-[560px] text-judul leading-[1.6] text-teks-2">
                    Penugasan, permintaan dokumen ke unit, kertas kerja, dan laporan audit tersimpan di satu tempat, dengan akses sesuai peran dan setiap aktivitas tercatat.
                </p>
                <div className="grid max-w-[640px] grid-cols-[repeat(auto-fit,minmax(180px,1fr))] gap-4">
                    {features.map((feature) => (
                        <div key={feature.title} className="flex flex-col gap-2">
                            <span className="text-aksen">
                                <Ikon name={feature.icon} size={22} />
                            </span>
                            <span className="text-isi-besar font-semibold">{feature.title}</span>
                            <span className="text-isi leading-normal text-teks-2">{feature.text}</span>
                        </div>
                    ))}
                </div>
            </section>

            <section
                aria-labelledby="judul-masuk"
                className="flex min-w-0 flex-[1_1_360px] flex-col gap-5 rounded-kartu border border-garis bg-permukaan p-8 md:max-w-kartu-sempit max-md:px-5 max-md:py-6"
            >
                <div className="flex flex-col gap-1.5">
                    <h2 id="judul-masuk" className="text-h2 font-semibold">
                        Masuk
                    </h2>
                    <p className="text-isi leading-normal text-teks-2">Gunakan akun Google @vidatra.sch.id Anda.</p>
                </div>

                {flash?.error && <Alert>{flash.error}</Alert>}

                {/* Tautan biasa, bukan <Link>: alur OAuth harus berpindah halaman penuh ke Google. */}
                <a
                    href="/auth/google/redirect"
                    className="flex h-12 items-center justify-center gap-2.5 rounded-kontrol border border-garis-kontrol bg-permukaan text-isi-besar font-medium text-teks hover:bg-netral-latar"
                >
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                        <path fill="#4285F4" d="M22.5 12.3c0-.8-.1-1.5-.2-2.2H12v4.2h5.9c-.3 1.4-1 2.5-2.2 3.3v2.7h3.6c2-1.9 3.2-4.7 3.2-8z" />
                        <path fill="#34A853" d="M12 23c3 0 5.5-1 7.3-2.7l-3.6-2.7c-1 .7-2.2 1.1-3.7 1.1-2.9 0-5.3-1.9-6.2-4.5H2.1v2.8C3.9 20.6 7.7 23 12 23z" />
                        <path fill="#FBBC05" d="M5.8 14.2c-.2-.7-.4-1.4-.4-2.2s.1-1.5.4-2.2V7H2.1C1.4 8.5 1 10.2 1 12s.4 3.5 1.1 5z" />
                        <path fill="#EA4335" d="M12 5.4c1.6 0 3.1.6 4.2 1.7l3.2-3.2C17.5 2.1 15 1 12 1 7.7 1 3.9 3.4 2.1 7l3.7 2.8C6.7 7.3 9.1 5.4 12 5.4z" />
                    </svg>
                    Masuk dengan Google
                </a>

                <ul className="flex flex-col gap-2.5 border-t border-garis-dalam pt-4 text-ket leading-normal text-teks-2">
                    {notes.map((note) => (
                        <li key={note} className="flex gap-2">
                            <span className="mt-[7px] size-1.5 shrink-0 rounded-full bg-aksen" />
                            {note}
                        </li>
                    ))}
                </ul>
            </section>
        </SimpleLayout>
    );
}
