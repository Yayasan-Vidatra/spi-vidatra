import { Form, Link, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { NavigationLinks } from './BilahSamping';
import Ikon from './Ikon';
import Logo from './Logo';
import { activeItem, navigationFor } from './navigation';
import useDismiss from './useDismiss';

export function initialsOf(name) {
    const words = (name ?? '').trim().split(/[\s._-]+/).filter(Boolean);

    return (words.length > 1 ? words[0][0] + words[1][0] : (words[0] ?? '?').slice(0, 2)).toUpperCase();
}

const roundButton = 'relative flex size-kontrol shrink-0 cursor-pointer items-center justify-center rounded-full text-teks-2 hover:bg-aksen-tint hover:text-teks';
const menuItem = 'flex min-h-kontrol items-center rounded-kontrol px-3 text-teks hover:bg-netral-latar';

function SearchField({ url }) {
    const query = url.startsWith('/cari') ? (new URLSearchParams(url.split('?')[1]).get('q') ?? '') : '';

    return (
        <Form action="/cari" method="get" role="search" className="min-w-0 max-w-[640px] flex-1">
            <label className="flex h-12 items-center gap-3 rounded-full bg-permukaan px-5 text-teks-3 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-aksen max-md:px-4">
                <Ikon name="cari" size={18} />
                <input
                    key={query}
                    type="search"
                    name="q"
                    maxLength={100}
                    defaultValue={query}
                    placeholder="Cari berkas"
                    aria-label="Cari berkas"
                    className="min-w-0 flex-1 bg-transparent text-isi text-teks outline-none placeholder:text-teks-3"
                />
            </label>
        </Form>
    );
}

/**
 * Pilihan peran bagi pemegang dua peran (US-56). Mengganti peran memuat Beranda dengan menu dan hak akses peran baru.
 */
function RoleSwitcher({ roles, onSwitch }) {
    return (
        <div role="group" aria-label="Peran" className="flex flex-col border-b border-garis-dalam py-1">
            <span className="px-3 pt-1.5 text-ket text-teks-3">Bekerja sebagai</span>
            {roles.map((role) =>
                role.is_active ? (
                    <span key={role.slug} aria-current="true" className="flex min-h-kontrol items-center justify-between gap-2 px-3 font-semibold text-aksen-tua">
                        {role.name}
                        <Ikon name="centang" size={16} />
                    </span>
                ) : (
                    <Link
                        key={role.slug}
                        href="/keamanan/pilih-peran"
                        method="post"
                        data={{ role: role.slug }}
                        as="button"
                        onClick={onSwitch}
                        className={`${menuItem} w-full cursor-pointer text-left`}
                    >
                        Ganti ke {role.name}
                    </Link>
                ),
            )}
        </div>
    );
}

/**
 * Avatar dengan peran aktif di sampingnya (≥1280px) dan menu akun.
 */
function AccountMenu({ user }) {
    const roles = user.roles ?? [];
    const [isOpen, setIsOpen] = useState(false);
    const close = useCallback(() => setIsOpen(false), []);
    const ref = useDismiss(isOpen, close);

    return (
        <div ref={ref} className="relative">
            <button
                type="button"
                aria-label="Menu akun"
                aria-expanded={isOpen}
                aria-haspopup="true"
                onClick={() => setIsOpen((current) => !current)}
                className="flex min-h-kontrol cursor-pointer items-center gap-2.5 rounded-full text-isi font-semibold text-teks hover:bg-aksen-tint xl:bg-permukaan xl:py-1 xl:pr-1.5 xl:pl-4"
            >
                <span className="whitespace-nowrap max-xl:hidden">{user.role}</span>
                <span className="flex size-10 items-center justify-center rounded-full bg-aksen text-ket font-bold text-white xl:size-9">{initialsOf(user.name)}</span>
            </button>
            {isOpen && (
                <div className="absolute top-full right-0 z-30 mt-2 w-72 max-w-[calc(100vw-32px)] rounded-kartu border border-garis bg-permukaan p-2 text-isi shadow-[0_12px_32px_rgba(20,33,61,0.16)]">
                    <div className="flex flex-col gap-1 border-b border-garis-dalam px-3 pt-2 pb-3">
                        <span className="font-bold break-words">{user.name}</span>
                        <span className="text-ket break-all text-teks-3">{user.email}</span>
                        {user.role && roles.length === 0 && <span className="text-ket text-teks-2">{user.role}</span>}
                    </div>
                    {roles.length > 0 && <RoleSwitcher roles={roles} onSwitch={close} />}
                    <Link href="/logout" method="post" as="button" className={`${menuItem} mt-1 w-full cursor-pointer text-left`}>
                        Keluar
                    </Link>
                </div>
            )}
        </div>
    );
}

/**
 * Bilah atas aplikasi (mockup redesign): kolom cari, notifikasi, dan akun; di bawah 1024px juga logo, karena menu sampingnya
 * diganti navigasi bawah. Sebelum 2FA dan pernyataan kerahasiaan selesai, server tidak mengirim auth.user: hanya logo dan
 * tombol Keluar.
 */
export default function BilahAtas() {
    const { props, url } = usePage();
    const { auth } = props;
    const user = auth?.user;
    const can = auth?.can ?? {};
    const hasRoleChoice = (user?.roles?.length ?? 0) > 0;
    const hasUnread = (user?.unread_notification_count ?? 0) > 0;

    return (
        <header className="sticky top-0 z-30 bg-latar print:hidden">
            <div className="flex min-h-bilah items-center gap-4 px-4 max-md:gap-2 lg:pr-6 lg:pl-0">
                <Link href={user ? '/dasbor' : '/'} className={`flex shrink-0 items-center gap-2.5 text-isi-besar font-bold text-teks ${user ? 'lg:hidden' : 'lg:pl-6'}`}>
                    <Logo />
                    <span className={can.searchFiles ? 'max-md:sr-only' : ''}>Folder Kerja SPI</span>
                </Link>

                {user && can.searchFiles && <SearchField url={url} />}

                <div className="ml-auto flex shrink-0 items-center gap-2 max-md:gap-0.5">
                    {user ? (
                        <>
                            <Link href="/dasbor#notifikasi" aria-label={hasUnread ? 'Notifikasi, ada yang belum dibaca' : 'Notifikasi'} className={roundButton}>
                                <Ikon name="lonceng" size={22} />
                                {hasUnread && <span className="absolute top-2 right-2 size-2.5 rounded-full border-2 border-latar bg-titik" />}
                            </Link>
                            <AccountMenu user={user} />
                        </>
                    ) : (
                        auth?.isSignedIn && <SignOutButton />
                    )}
                </div>
            </div>
            {/* Peran aktif selalu terlihat (US-56): di samping avatar bila muat, selain itu di baris tipis di bawah bilah. */}
            {hasRoleChoice && (
                <p className="px-4 pb-2 text-ket text-aksen-tua lg:pl-2 xl:sr-only">
                    Bekerja sebagai <span className="font-bold">{user.role}</span>
                </p>
            )}
        </header>
    );
}

function Drawer({ items, current, onClose }) {
    const panelRef = useRef(null);

    useEffect(() => {
        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        document.addEventListener('keydown', onKeyDown);
        panelRef.current?.querySelector('a, button')?.focus();

        return () => document.removeEventListener('keydown', onKeyDown);
    }, [onClose]);

    return (
        <div className="fixed inset-0 z-40 lg:hidden">
            <div className="absolute inset-0 bg-teks/45" aria-hidden="true" onClick={onClose} />
            <div
                ref={panelRef}
                role="dialog"
                aria-modal="true"
                aria-label="Menu navigasi"
                className="absolute inset-x-0 bottom-0 flex max-h-[85dvh] flex-col gap-3 overflow-y-auto rounded-t-panel bg-permukaan px-4 pt-4 pb-[max(20px,env(safe-area-inset-bottom))]"
            >
                <div className="flex items-center justify-between gap-3 pl-3">
                    <span className="text-judul font-bold">Menu</span>
                    <button type="button" aria-label="Tutup menu" onClick={onClose} className={roundButton}>
                        <Ikon name="tutup" size={20} />
                    </button>
                </div>
                <NavigationLinks items={items} current={current} onNavigate={onClose} />
            </div>
        </div>
    );
}

/** Jumlah tempat di navigasi bawah; bila menunya lebih banyak, tempat terakhir menjadi "Lainnya". */
export const PhoneNavigationCount = 4;

/**
 * Navigasi bawah (di bawah 1024px): menu utama dekat jempol, sisanya di lembar "Lainnya".
 */
export function NavigasiBawah() {
    const { props, url } = usePage();
    const [isDrawerOpen, setIsDrawerOpen] = useState(false);
    const closeDrawer = useCallback(() => setIsDrawerOpen(false), []);
    const items = navigationFor(props.auth);
    const current = activeItem(items, url);
    const hasMore = items.length > PhoneNavigationCount;
    const barItems = hasMore ? items.slice(0, PhoneNavigationCount - 1) : items;
    const isMoreActive = hasMore && current !== undefined && !barItems.includes(current);
    const itemClass = (isCurrent) => `flex min-w-0 flex-1 cursor-pointer flex-col items-center gap-0.5 pt-2 text-chip ${isCurrent ? 'font-bold text-aksen-tua' : 'font-medium text-teks-2'}`;
    const pill = (isCurrent, icon, badge) => (
        <span className={`relative flex h-8 w-14 items-center justify-center rounded-full ${isCurrent ? 'bg-aksen-aktif' : ''}`}>
            <Ikon name={icon} size={22} />
            {badge > 0 && <span className="absolute top-1 right-3 size-2.5 rounded-full border-2 border-latar bg-titik" />}
        </span>
    );

    if (items.length < 2) {
        return null;
    }

    return (
        <>
            <nav aria-label="Navigasi bawah" className="fixed inset-x-0 bottom-0 z-20 flex h-[calc(var(--spacing-nav-hp)+env(safe-area-inset-bottom))] items-start border-t border-garis bg-latar px-1 lg:hidden print:hidden">
                {barItems.map((item) => (
                    <Link key={item.href} href={item.href} aria-current={item === current ? 'page' : undefined} className={itemClass(item === current)}>
                        {pill(item === current, item.icon, item.badge)}
                        {item.short ?? item.label}
                    </Link>
                ))}
                {hasMore && (
                    <button type="button" aria-expanded={isDrawerOpen} onClick={() => setIsDrawerOpen(true)} className={itemClass(isMoreActive)}>
                        {pill(isMoreActive, 'menu')}
                        Lainnya
                    </button>
                )}
            </nav>
            {isDrawerOpen && <Drawer items={items} current={current} onClose={closeDrawer} />}
        </>
    );
}

export function SignOutButton() {
    return (
        <Link
            href="/logout"
            method="post"
            as="button"
            className="h-kontrol cursor-pointer rounded-full border border-garis-kontrol bg-permukaan px-5 text-isi font-semibold hover:bg-netral-latar"
        >
            Keluar
        </Link>
    );
}
