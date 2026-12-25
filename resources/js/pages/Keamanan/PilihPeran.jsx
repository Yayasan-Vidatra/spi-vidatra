import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import Badge from '../../components/Badge';
import { buttonClass } from '../../components/Button';
import Ikon from '../../components/Ikon';
import SimpleLayout, { SimpleCard } from '../../layouts/SimpleLayout';

const descriptions = {
    'kepala-spi': 'Membuat dan menutup penugasan, mengatur tim, dan melihat semua pekerjaan SPI.',
    'auditor-spi': 'Mengerjakan penugasan tempat Anda ditunjuk dan memeriksa dokumen unit.',
};

/**
 * H-20 Pilih Peran (US-55, US-56): satu tombol per peran, langsung berlaku saat dipilih. Dibuka setelah masuk, dan dari
 * halaman galat atau notifikasi saat halamannya memerlukan peran lain.
 */
export default function PilihPeran({ roles }) {
    const [chosenSlug, setChosenSlug] = useState(null);
    const [error, setError] = useState(null);
    const activeRole = roles.find((role) => role.is_active);

    const choose = (slug) =>
        router.post(
            '/keamanan/pilih-peran',
            { role: slug },
            {
                onStart: () => setChosenSlug(slug),
                onError: (errors) => setError(errors.role),
                onFinish: () => setChosenSlug(null),
            },
        );

    return (
        <SimpleLayout>
            <Head title="Pilih peran" />
            <SimpleCard
                icon={<Ikon name="perisai" size={24} />}
                title={activeRole ? 'Ganti peran' : 'Pilih peran'}
                description={
                    activeRole
                        ? `Anda sedang bekerja sebagai ${activeRole.name}.`
                        : 'Akun Anda memegang dua peran. Pilih yang dipakai sekarang; Anda bisa menggantinya kapan saja di menu akun.'
                }
            >
                {error && <Alert>{error}</Alert>}
                <ul className="flex flex-col gap-3">
                    {roles.map((role) => (
                        <li key={role.slug}>
                            <button
                                type="button"
                                disabled={chosenSlug !== null}
                                onClick={() => choose(role.slug)}
                                className="flex w-full cursor-pointer flex-col gap-1 rounded-kontrol border border-garis-kontrol bg-permukaan px-4 py-3.5 text-left hover:border-aksen hover:bg-aksen-tint disabled:cursor-default disabled:opacity-60"
                            >
                                <span className="flex flex-wrap items-center gap-2 text-isi-besar font-semibold text-teks">
                                    {role.name}
                                    {role.is_active && <Badge tone="aksen">Dipakai sekarang</Badge>}
                                </span>
                                {descriptions[role.slug] && <span className="text-isi leading-normal text-teks-2">{descriptions[role.slug]}</span>}
                            </button>
                        </li>
                    ))}
                </ul>
                {activeRole && (
                    <Link href="/dasbor" className={buttonClass({ variant: 'secondary' })}>
                        Kembali ke Beranda
                    </Link>
                )}
            </SimpleCard>
        </SimpleLayout>
    );
}
