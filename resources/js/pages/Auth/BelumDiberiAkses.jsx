import { Head, Link, usePage } from '@inertiajs/react';
import Ikon from '../../components/Ikon';
import SimpleLayout, { SimpleCard } from '../../layouts/SimpleLayout';

export default function BelumDiberiAkses() {
    const { flash } = usePage();

    return (
        <SimpleLayout>
            <Head title="Belum diberi akses" />
            <SimpleCard
                icon={<Ikon name="gembok" size={24} />}
                title="Akun Anda belum diberi akses"
                description={
                    <div className="flex flex-col gap-2">
                        <p>
                            {flash?.email ? (
                                <>
                                    Akun <span className="font-medium text-teks">{flash.email}</span> sudah dikenali, tetapi belum memiliki peran di Folder Kerja SPI, atau
                                    belum ditetapkan unitnya bila berperan PIC Unit.
                                </>
                            ) : (
                                'Akun Anda sudah dikenali, tetapi belum memiliki peran di Folder Kerja SPI, atau belum ditetapkan unitnya bila berperan PIC Unit.'
                            )}
                        </p>
                        <p>Hubungi Admin IT Yayasan untuk meminta akses.</p>
                    </div>
                }
            >
                <Link href="/login" className="tautan self-start text-isi font-medium">
                    Kembali ke halaman masuk
                </Link>
            </SimpleCard>
        </SimpleLayout>
    );
}
