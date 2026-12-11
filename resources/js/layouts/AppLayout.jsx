import { usePage } from '@inertiajs/react';
import Alert from '../components/Alert';
import BilahAtas from '../components/BilahAtas';

/**
 * Kerangka semua halaman setelah masuk: bilah atas dan kolom isi 1200px dengan padding samping 32/24/16px dan jarak
 * antarblok 32px (24px di HP). `rapat` untuk halaman rincian (padding atas 32px, bukan 40px).
 */
export default function AppLayout({ children, rapat = false }) {
    const { flash } = usePage();

    return (
        <div className="min-h-screen">
            <BilahAtas />
            <main className={`wadah flex flex-col gap-8 pb-14 max-md:gap-6 ${rapat ? 'pt-8' : 'pt-10'}`}>
                {flash?.success && <Alert tone="sukses" className="text-isi">{flash.success}</Alert>}
                {flash?.warning && <Alert tone="peringatan" className="text-isi">{flash.warning}</Alert>}
                {children}
            </main>
        </div>
    );
}
