import { Form, Link, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Ikon from './Ikon';
import Logo from './Logo';

/**
 * Urutan tetap navigasi utama; yang tampil hanya yang diizinkan untuk peran pengguna (izin dari server).
 */
const navigation = [
    { label: 'Dasbor', href: '/dasbor', isAllowed: () => true },
    { label: 'Permintaan Dokumen', href: '/permintaan-dokumen', isAllowed: (can) => can.viewDocumentRequests },
    { label: 'Penugasan', href: '/penugasan', isAllowed: (can) => can.viewAssignments },
    { label: 'Laporan Penugasan', href: '/laporan/penugasan', isAllowed: (can) => can.viewAssignmentReports },
    { label: 'Persetujuan', href: '/persetujuan', isAllowed: (can) => can.viewApprovals },
    { label: 'Log Audit', href: '/log-audit', isAllowed: (can) => can.viewAuditLog },
    { label: 'Regulasi dan Templat', href: '/folder-umum', isAllowed: (can) => can.viewGeneralFolders },
    { label: 'Dibagikan kepada Saya', href: '/dibagikan', isAllowed: (can) => can.viewSharedWithMe },
    { label: 'Sesi Aktif', href: '/sesi-aktif', isAllowed: (can) => can.viewActiveSessions },
    { label: 'Tempat Sampah', href: '/tempat-sampah', isAllowed: (can) => can.searchFiles },
    { label: 'Bidang PIC', href: '/bidang-pic', isAllowed: (can) => can.manageDivisions },
];

/** Jumlah item yang muat di bilah; sisanya masuk menu "Lainnya". */
export const VisibleNavigationCount = 5;

export function initialsOf(name) {
    const words = (name ?? '').trim().split(/[\s._-]+/).filter(Boolean);

    return (words.length > 1 ? words[0][0] + words[1][0] : (words[0] ?? '?').slice(0, 2)).toUpperCase();
}

function isActive(url, href) {
    const path = url.split(/[?#]/)[0];

    return path === href || path.startsWith(`${href}/`);
}

/**
 * Menutup menu saat klik di luar atau tombol Escape.
 */
function useDismiss(isOpen, close) {
    const ref = useRef(null);

    useEffect(() => {
        if (!isOpen) {
            return undefined;
        }

        const onPointerDown = (event) => {
            if (ref.current && !ref.current.contains(event.target)) {
                close();
            }
        };
        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                close();
            }
        };

        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('pointerdown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [isOpen, close]);

    return ref;
}

const roundButton = 'relative flex size-kontrol shrink-0 items-center justify-center rounded-full border border-garis bg-permukaan text-netral hover:bg-netral-latar';
const menuPanel = 'absolute right-0 top-full z-30 mt-2 min-w-56 rounded-kartu border border-garis bg-permukaan p-2 text-isi';
const menuItem = 'flex min-h-kontrol items-center rounded-kontrol px-3 text-teks hover:bg-netral-latar';

function MoreMenu({ items, url }) {
    const [isOpen, setIsOpen] = useState(false);
    const ref = useDismiss(isOpen, () => setIsOpen(false));
    const hasActive = items.some((item) => isActive(url, item.href));

    return (
        <div ref={ref} className="relative flex">
            <button
                type="button"
                aria-expanded={isOpen}
                aria-haspopup="true"
                onClick={() => setIsOpen((current) => !current)}
                className={`flex cursor-pointer items-center gap-1 border-b-2 px-2.5 font-medium lg:max-xl:px-1.5 ${hasActive ? 'border-aksen text-teks' : 'border-transparent text-teks-2 hover:text-teks'}`}
            >
                Lainnya
                <Ikon name="chevron" size={14} />
            </button>
            {isOpen && (
                <div className={menuPanel}>
                    {items.map((item) => (
                        <Link
                            key={item.href}
                            href={item.href}
                            aria-current={isActive(url, item.href) ? 'page' : undefined}
                            onClick={() => setIsOpen(false)}
                            className={`${menuItem} ${isActive(url, item.href) ? 'font-medium text-aksen-tua' : ''}`}
                        >
                            {item.label}
                        </Link>
                    ))}
                </div>
            )}
        </div>
    );
}

/**
 * Pilihan peran bagi pemegang dua peran (US-56). Mengganti peran memuat Dasbor dengan menu dan hak akses peran baru.
 */
function RoleSwitcher({ roles, onSwitch }) {
    return (
        <div role="group" aria-label="Peran" className="flex flex-col border-b border-garis-dalam py-1">
            <span className="px-3 pt-1.5 text-ket text-teks-3">Bekerja sebagai</span>
            {roles.map((role) =>
                role.is_active ? (
                    <span key={role.slug} aria-current="true" className="flex min-h-kontrol items-center justify-between gap-2 px-3 font-medium text-aksen-tua">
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

function AccountMenu({ user }) {
    const roles = user.roles ?? [];
    const [isOpen, setIsOpen] = useState(false);
    const ref = useDismiss(isOpen, () => setIsOpen(false));

    return (
        <div ref={ref} className="relative">
            <button
                type="button"
                aria-label="Menu akun"
                aria-expanded={isOpen}
                aria-haspopup="true"
                onClick={() => setIsOpen((current) => !current)}
                className="flex size-kontrol cursor-pointer items-center justify-center rounded-full bg-aksen-tint text-ket font-semibold text-aksen-tua"
            >
                {initialsOf(user.name)}
            </button>
            {isOpen && (
                <div className={`${menuPanel} w-72 max-w-[calc(100vw-32px)]`}>
                    <div className="flex flex-col gap-1 border-b border-garis-dalam px-3 pt-2 pb-3">
                        <span className="font-semibold break-words">{user.name}</span>
                        <span className="text-ket break-all text-teks-3">{user.email}</span>
                        {user.role && roles.length === 0 && <span className="text-ket text-teks-2">{user.role}</span>}
                    </div>
                    {roles.length > 0 && <RoleSwitcher roles={roles} onSwitch={() => setIsOpen(false)} />}
                    <Link href="/logout" method="post" as="button" className={`${menuItem} mt-1 w-full cursor-pointer text-left`}>
                        Keluar
                    </Link>
                </div>
            )}
        </div>
    );
}

function Drawer({ items, url, canSearch, onClose }) {
    const panelRef = useRef(null);

    useEffect(() => {
        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        document.addEventListener('keydown', onKeyDown);
        panelRef.current?.querySelector('a, button, input')?.focus();

        return () => document.removeEventListener('keydown', onKeyDown);
    }, [onClose]);

    return (
        <div className="fixed inset-0 z-40 lg:hidden">
            <div className="absolute inset-0 bg-teks/40" aria-hidden="true" onClick={onClose} />
            <div
                ref={panelRef}
                role="dialog"
                aria-modal="true"
                aria-label="Menu navigasi"
                className="absolute inset-y-0 right-0 flex w-80 max-w-[calc(100%-48px)] flex-col gap-4 overflow-y-auto bg-permukaan p-4"
            >
                <div className="flex items-center justify-between gap-3">
                    <span className="text-isi-besar font-semibold">Menu</span>
                    <button type="button" aria-label="Tutup menu" onClick={onClose} className={`${roundButton} cursor-pointer rounded-kontrol`}>
                        <Ikon name="tutup" size={20} />
                    </button>
                </div>
                {canSearch && (
                    <Form action="/cari" method="get" role="search" onSuccess={onClose}>
                        <label className="flex h-kontrol items-center gap-2 rounded-kontrol border border-garis-kontrol px-3 text-teks-3">
                            <Ikon name="cari" />
                            <input
                                type="search"
                                name="q"
                                maxLength={100}
                                placeholder="Cari berkas"
                                aria-label="Cari berkas"
                                className="min-w-0 flex-1 text-isi text-teks outline-none"
                            />
                        </label>
                    </Form>
                )}
                <nav aria-label="Navigasi utama" className="flex flex-col gap-1 text-isi-besar">
                    {items.map((item) => (
                        <Link
                            key={item.href}
                            href={item.href}
                            onClick={onClose}
                            aria-current={isActive(url, item.href) ? 'page' : undefined}
                            className={`flex min-h-kontrol items-center rounded-kontrol px-3 ${
                                isActive(url, item.href) ? 'bg-aksen-tint font-medium text-aksen-tua' : 'text-teks-2 hover:bg-netral-latar hover:text-teks'
                            }`}
                        >
                            {item.label}
                        </Link>
                    ))}
                </nav>
            </div>
        </div>
    );
}

/**
 * Bilah atas aplikasi (prd/mockup/BilahAtas.dc.html): logo, navigasi per peran dengan garis bawah aksen pada item aktif,
 * tombol cari dan notifikasi 44px, avatar inisial dengan menu akun, dan tombol menu yang membuka drawer di bawah 1024px.
 * Sebelum 2FA dan pernyataan kerahasiaan selesai, server tidak mengirim auth.user: hanya logo dan tombol Keluar.
 */
export default function BilahAtas() {
    const { props, url } = usePage();
    const { auth } = props;
    const [isDrawerOpen, setIsDrawerOpen] = useState(false);
    const user = auth?.user;
    const can = auth?.can ?? {};
    const items = user ? navigation.filter((item) => item.isAllowed(can)) : [];
    const barItems = items.slice(0, VisibleNavigationCount);
    const moreItems = items.slice(VisibleNavigationCount);
    const hasRoleChoice = (user?.roles?.length ?? 0) > 0;
    const hasUnread = (user?.unread_notification_count ?? 0) > 0;

    return (
        <header className="border-b border-garis bg-permukaan">
            <div className="wadah flex min-h-16 items-center gap-x-8 gap-y-4 lg:max-xl:gap-x-4">
                <Link href={user ? '/dasbor' : '/'} className="flex shrink-0 items-center gap-2.5 text-isi-besar font-semibold text-teks">
                    <Logo />
                    {/* Di 1024–1279px jarak dan padding item dirapatkan agar nama aplikasi, lima item navigasi, dan "Lainnya" muat; di bawah 480px nama disembunyikan. */}
                    <span className="max-[479px]:sr-only">Folder Kerja SPI</span>
                </Link>

                {items.length > 0 && (
                    <nav aria-label="Navigasi utama" className="flex flex-auto gap-1 self-stretch text-isi max-lg:hidden">
                        {barItems.map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                aria-current={isActive(url, item.href) ? 'page' : undefined}
                                className={`flex items-center border-b-2 px-2.5 font-medium whitespace-nowrap lg:max-xl:px-1.5 ${
                                    isActive(url, item.href) ? 'border-aksen text-teks' : 'border-transparent text-teks-2 hover:text-teks'
                                }`}
                            >
                                {item.label}
                            </Link>
                        ))}
                        {moreItems.length > 0 && <MoreMenu items={moreItems} url={url} />}
                    </nav>
                )}

                <div className="ml-auto flex items-center gap-2">
                    {user ? (
                        <>
                            {can.searchFiles && (
                                <Link href="/cari" aria-label="Cari berkas" className={roundButton}>
                                    <Ikon name="cari" size={18} />
                                </Link>
                            )}
                            <Link href="/dasbor#notifikasi" aria-label={hasUnread ? 'Notifikasi, ada yang belum dibaca' : 'Notifikasi'} className={roundButton}>
                                <Ikon name="lonceng" size={18} />
                                {hasUnread && <span className="absolute top-2 right-[9px] size-2 rounded-full bg-titik" />}
                            </Link>
                            {hasRoleChoice && (
                                <span className="ml-1 text-ket font-medium whitespace-nowrap text-aksen-tua max-xl:hidden">
                                    <span className="sr-only">Bekerja sebagai </span>
                                    {user.role}
                                </span>
                            )}
                            <AccountMenu user={user} />
                            <button
                                type="button"
                                aria-label="Buka menu"
                                aria-expanded={isDrawerOpen}
                                onClick={() => setIsDrawerOpen(true)}
                                className={`${roundButton} cursor-pointer rounded-kontrol text-teks lg:hidden`}
                            >
                                <Ikon name="menu" size={20} />
                            </button>
                        </>
                    ) : (
                        auth?.isSignedIn && <SignOutButton />
                    )}
                </div>
            </div>
            {/* Peran aktif selalu terlihat (US-56): di samping avatar bila muat, selain itu di baris tipis di bawah bilah. */}
            {hasRoleChoice && (
                <div className="border-t border-garis-dalam bg-aksen-tint xl:hidden">
                    <p className="wadah py-1 text-ket text-aksen-tua">
                        Bekerja sebagai <span className="font-semibold">{user.role}</span>
                    </p>
                </div>
            )}
            {isDrawerOpen && <Drawer items={items} url={url} canSearch={can.searchFiles} onClose={() => setIsDrawerOpen(false)} />}
        </header>
    );
}

export function SignOutButton() {
    return (
        <Link
            href="/logout"
            method="post"
            as="button"
            className="h-10 cursor-pointer rounded-kontrol border border-garis-kontrol bg-permukaan px-3.5 text-isi font-medium hover:bg-netral-latar"
        >
            Keluar
        </Link>
    );
}
