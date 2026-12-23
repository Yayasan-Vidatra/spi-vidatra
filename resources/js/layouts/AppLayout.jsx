import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../components/Alert';
import BilahAtas from '../components/BilahAtas';
import Ikon from '../components/Ikon';

/**
 * Pesan hasil tindakan, menempel di tepi atas layar saat halaman digulir. Wadahnya selalu ada agar pembaca layar
 * mengumumkan isinya; lapisannya di bawah menu (z-30) dan drawer (z-40), dan bisa ditutup agar tidak menghalangi isi.
 */
function FlashMessages({ flash }) {
    const [closedFlash, setClosedFlash] = useState(null);
    const messages = [
        ['sukses', flash?.success],
        ['peringatan', flash?.warning],
    ].filter(([, message]) => message);
    const isVisible = messages.length > 0 && closedFlash !== flash;

    return (
        <div role="status" className="wadah pointer-events-none sticky top-0 z-20">
            {isVisible && (
                <div data-pesan-flash className="flex flex-col gap-2 pt-3">
                    {messages.map(([tone, message]) => (
                        <Alert key={tone} tone={tone} role="none" className="pointer-events-auto flex items-start justify-between gap-3 border border-garis text-isi">
                            <span className="min-w-0 break-words">{message}</span>
                            <button type="button" aria-label="Tutup pesan" onClick={() => setClosedFlash(flash)} className="-my-2.5 -mr-3 flex size-kontrol shrink-0 cursor-pointer items-center justify-center">
                                <Ikon name="tutup" size={16} />
                            </button>
                        </Alert>
                    ))}
                </div>
            )}
        </div>
    );
}

/**
 * Kerangka semua halaman setelah masuk: bilah atas dan kolom isi 1200px dengan padding samping 32/24/16px dan jarak
 * antarblok 32px (24px di HP). `rapat` untuk halaman rincian (padding atas 32px, bukan 40px).
 */
export default function AppLayout({ children, rapat = false }) {
    const { flash } = usePage();

    return (
        <div className="min-h-screen">
            <BilahAtas />
            <FlashMessages flash={flash} />
            <main className={`wadah flex flex-col gap-8 pb-14 max-md:gap-6 ${rapat ? 'pt-8' : 'pt-10'}`}>
                {children}
            </main>
        </div>
    );
}
