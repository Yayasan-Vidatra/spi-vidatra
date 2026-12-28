import { usePage } from '@inertiajs/react';
import ActionMenu from './ActionMenu';
import Ikon from './Ikon';

/**
 * Tombol "Baru": tindakan halaman ini lebih dulu (unggah, folder baru), lalu yang selalu ada menurut izin peran. `melayang`
 * untuk tombol bulat di atas navigasi bawah HP.
 */
export default function MenuBaru({ pageActions = [], melayang = false }) {
    const can = usePage().props.auth?.can ?? {};
    const actions = [
        ...pageActions.filter(Boolean),
        can.createDocumentRequests && { label: 'Minta dokumen', icon: 'masuk', href: '/permintaan-dokumen/buat' },
        can.createAssignments && { label: 'Penugasan baru', icon: 'koper', href: '/penugasan/buat' },
    ].filter((action, index, all) => action && all.findIndex((entry) => entry && entry.label === action.label) === index);

    if (melayang) {
        return (
            <ActionMenu
                title="Baru"
                actions={actions}
                placement="atas"
                className="fixed right-4 bottom-[calc(var(--spacing-nav-hp)+env(safe-area-inset-bottom)+16px)] z-20 has-data-menu:z-50 lg:hidden print:hidden"
                trigger={(props) => (
                    <button type="button" aria-label="Baru" className="flex size-15 cursor-pointer items-center justify-center rounded-kartu bg-aksen text-white shadow-[0_10px_24px_rgba(0,51,153,0.34)] hover:bg-aksen-tua" {...props}>
                        <Ikon name="tambah" size={28} />
                    </button>
                )}
            />
        );
    }

    return (
        <ActionMenu
            title="Baru"
            actions={actions}
            align="left"
            className="relative self-start"
            trigger={(props) => (
                <button
                    type="button"
                    className="flex h-13 cursor-pointer items-center gap-3 rounded-[16px] bg-aksen pr-6 pl-5 text-isi-besar font-bold text-white shadow-[0_6px_16px_rgba(0,51,153,0.26)] hover:bg-aksen-tua"
                    {...props}
                >
                    <Ikon name="tambah" size={20} />
                    Baru
                </button>
            )}
        />
    );
}
