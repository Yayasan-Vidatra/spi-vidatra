import { Link, usePage } from '@inertiajs/react';
import { SignOutButton } from '../components/BilahAtas';
import Logo from '../components/Logo';

/**
 * Halaman sederhana (prd/mockup/Verifikasi.dc.html): bilah atas berisi logo saja, isi di tengah, dan kaki halaman.
 * Dipakai sebelum masuk, sebelum 2FA dan pernyataan kerahasiaan selesai, dan untuk halaman galat. `headerEnd` mengganti
 * tombol Keluar di kanan bilah atas; `lebar` membuat kolom isi 1200px seperti halaman masuk, bukan kolom 440px di tengah.
 */
export default function SimpleLayout({ children, headerEnd, lebar = false }) {
    const { props } = usePage();
    const isSignedIn = props.auth?.isSignedIn;

    return (
        <div className="flex min-h-screen flex-col">
            <header className="border-b border-garis bg-permukaan">
                <div className="wadah flex min-h-16 items-center justify-between gap-4">
                    <Link href="/" className="flex items-center gap-2.5 text-isi-besar font-semibold text-teks">
                        <Logo />
                        Folder Kerja SPI
                    </Link>
                    {headerEnd ?? (isSignedIn && <SignOutButton />)}
                </div>
            </header>

            <main
                className={
                    lebar
                        ? 'wadah flex flex-1 flex-wrap items-center gap-x-16 gap-y-12 py-16 max-md:gap-8 max-md:pt-8 max-md:pb-10'
                        : 'wadah flex flex-1 flex-col items-center gap-5 py-16'
                }
            >
                {children}
            </main>

            <footer className="border-t border-garis bg-permukaan">
                <div className="wadah flex flex-wrap justify-between gap-2 py-5 text-ket text-teks-3">
                    <span>© {new Date().getFullYear()} Yayasan Vidatra</span>
                    <span>Sistem internal. Akses terbatas dan setiap aktivitas tercatat.</span>
                </div>
            </footer>
        </div>
    );
}

/**
 * Kartu tengah 440px untuk halaman sederhana: ikon 48px, judul 22px (dengan teks kecil di atasnya), keterangan, lalu isi.
 */
export function SimpleCard({ as: Tag = 'section', icon, eyebrow, title, description, children, className = '', ...props }) {
    return (
        <Tag
            className={`flex w-full max-w-kartu-sempit flex-col gap-5 rounded-kartu border border-garis bg-permukaan p-8 max-md:px-5 max-md:py-6 ${className}`}
            {...props}
        >
            {icon && <span className="flex size-12 items-center justify-center rounded-kartu bg-aksen-tint text-aksen">{icon}</span>}
            <div className="flex flex-col gap-1.5">
                {eyebrow && <span className="text-ket text-teks-3">{eyebrow}</span>}
                <h1 className="text-h2 font-semibold">{title}</h1>
                {description && <div className="text-isi leading-normal text-teks-2">{description}</div>}
            </div>
            {children}
        </Tag>
    );
}
