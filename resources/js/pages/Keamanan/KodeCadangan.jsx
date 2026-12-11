import { Head, Link, usePage } from '@inertiajs/react';
import { buttonClass } from '../../components/Button';
import Ikon from '../../components/Ikon';
import SimpleLayout, { SimpleCard } from '../../layouts/SimpleLayout';

export default function KodeCadangan() {
    const { flash } = usePage();
    const recoveryCodes = flash?.recoveryCodes ?? [];

    return (
        <SimpleLayout>
            <Head title="Kode cadangan" />
            <SimpleCard
                icon={<Ikon name="perisai" size={24} />}
                title="Kode cadangan 2FA"
                description={
                    recoveryCodes.length > 0 ? (
                        <>
                            Simpan kode ini di tempat aman. Setiap kode hanya bisa dipakai sekali untuk masuk jika perangkat autentikator Anda hilang. Kode ini{' '}
                            <strong className="font-semibold text-teks">tidak akan ditampilkan lagi</strong>.
                        </>
                    ) : (
                        'Kode cadangan hanya ditampilkan sekali, tepat setelah 2FA diaktifkan.'
                    )
                }
            >
                {recoveryCodes.length > 0 && (
                    <ul className="grid grid-cols-2 gap-2 rounded-kontrol bg-netral-latar p-4 font-mono text-isi">
                        {recoveryCodes.map((code) => (
                            <li key={code}>{code}</li>
                        ))}
                    </ul>
                )}
                <Link href="/dasbor" className={buttonClass({ size: 'lg' })}>
                    {recoveryCodes.length > 0 ? 'Saya sudah menyimpan kode ini' : 'Lanjut'}
                </Link>
            </SimpleCard>
        </SimpleLayout>
    );
}
