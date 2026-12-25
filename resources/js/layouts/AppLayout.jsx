import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../components/Alert';
import BilahAtas, { NavigasiBawah } from '../components/BilahAtas';
import BilahSamping from '../components/BilahSamping';
import Ikon from '../components/Ikon';
import MenuBaru from '../components/MenuBaru';

/**
 * Pesan hasil tindakan, menempel di bawah bilah atas saat halaman digulir. Wadahnya selalu ada agar pembaca layar
 * mengumumkan isinya; lapisannya di bawah bilah atas (z-30) dan menu (z-40), dan bisa ditutup agar tidak menghalangi isi.
 */
function FlashMessages({ flash }) {
    const [closedFlash, setClosedFlash] = useState(null);
    const messages = [
        ['sukses', flash?.success],
        ['peringatan', flash?.warning],
    ].filter(([, message]) => message);
    const isVisible = messages.length > 0 && closedFlash !== flash;

    return (
        <div role="status" className="wadah pointer-events-none sticky top-bilah z-20">
            {isVisible && (
                <div data-pesan-flash className="flex flex-col gap-2 pt-3">
                    {messages.map(([tone, message]) => (
                        <Alert key={tone} tone={tone} role="none" className="pointer-events-auto flex items-start justify-between gap-3 text-isi font-medium shadow-[0_6px_18px_rgba(20,33,61,0.14)]">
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

const floatingButtonPages = ['/dasbor', '/permintaan-dokumen', '/penugasan'];

/**
 * Kerangka semua halaman setelah masuk (mockup redesign): menu samping, bilah atas, dan panel putih berisi halaman. Di bawah
 * 1024px menu sampingnya menjadi navigasi bawah. `newActions` adalah tindakan halaman ini di tombol "Baru", dan `tree`
 * folder penugasan yang sedang dibuka untuk menu samping. `rapat` untuk halaman rincian (padding atas lebih kecil).
 */
export default function AppLayout({ children, rapat = false, newActions, tree }) {
    const { flash, props, url } = usePage();
    const isReady = Boolean(props?.auth?.user);
    // Di HP tombolnya hanya di halaman utama dan halaman yang punya tindakan sendiri, supaya tidak menutupi formulir.
    const hasFloatingButton = newActions?.some(Boolean) || floatingButtonPages.includes(url?.split(/[?#]/)[0]);

    return (
        <div className="flex min-h-dvh">
            {isReady && <BilahSamping tree={tree} pageActions={newActions} />}
            <div className="flex min-w-0 flex-1 flex-col">
                <BilahAtas />
                <div className={`flex flex-1 flex-col bg-permukaan max-lg:rounded-t-panel lg:mb-4 lg:rounded-panel print:rounded-none ${isReady ? 'lg:mr-4' : 'lg:mx-4'}`}>
                    <FlashMessages flash={flash} />
                    <main className={`wadah flex flex-col gap-6 max-lg:pb-[calc(var(--spacing-nav-hp)+env(safe-area-inset-bottom)+96px)] max-md:gap-5 lg:pb-12 ${rapat ? 'pt-6 max-md:pt-5' : 'pt-7 max-md:pt-5'}`}>
                        {children}
                    </main>
                </div>
            </div>
            {isReady && hasFloatingButton && <MenuBaru pageActions={newActions} melayang />}
            {isReady && <NavigasiBawah />}
        </div>
    );
}
