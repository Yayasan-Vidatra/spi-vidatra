import { Link, usePage } from '@inertiajs/react';
import Ikon from './Ikon';
import { FolderIkon, UnitBadge } from './Penanda';
import Logo from './Logo';
import MenuBaru from './MenuBaru';
import { activeItem, navigationFor } from './navigation';

/**
 * Folder satu penugasan di bawah menu Penugasan, supaya berpindah folder tidak perlu kembali ke daftarnya.
 */
function FolderTree({ tree }) {
    return (
        <div className="flex flex-col gap-0.5 pt-1 pb-2 pl-6">
            <Link href={tree.href} className="flex min-h-9 items-center gap-2 rounded-full px-2 text-ket font-bold text-teks hover:bg-aksen-tint">
                <UnitBadge unit={tree.unit} />
                <span className="min-w-0 truncate">{tree.title}</span>
            </Link>
            {tree.items.map((item) => (
                <Link
                    key={item.id}
                    href={item.href}
                    aria-current={item.isActive ? 'true' : undefined}
                    title={item.label}
                    className={`flex min-h-8 items-center gap-2.5 rounded-full px-3 text-ket ${item.isActive ? 'bg-aksen-aktif font-bold text-aksen-tua' : 'font-medium text-teks-2 hover:bg-aksen-tint hover:text-teks'}`}
                >
                    <FolderIkon size={16} />
                    <span className="min-w-0 truncate">{item.label}</span>
                </Link>
            ))}
        </div>
    );
}

export function NavigationLinks({ items, current, tree, onNavigate }) {
    const link = (item) => {
        const isCurrent = item === current;

        return (
            <div key={item.href}>
                <Link
                    href={item.href}
                    onClick={onNavigate}
                    aria-current={isCurrent ? 'page' : undefined}
                    className={`flex min-h-kontrol items-center gap-3 rounded-full px-4 text-isi ${isCurrent ? 'bg-aksen-aktif font-bold text-aksen-tua' : 'font-medium text-teks-2 hover:bg-aksen-tint hover:text-teks'}`}
                >
                    <Ikon name={item.icon} size={20} />
                    <span className="min-w-0 flex-1">{item.label}</span>
                    {item.badge > 0 && (
                        <span className="flex h-6 min-w-6 items-center justify-center rounded-full bg-titik px-1.5 text-chip font-bold text-white">
                            {item.badge}
                            <span className="sr-only"> menunggu diperiksa</span>
                        </span>
                    )}
                </Link>
                {tree && item.href === '/penugasan' && <FolderTree tree={tree} />}
            </div>
        );
    };
    const secondary = items.filter((item) => item.isSecondary);

    return (
        <nav aria-label="Navigasi utama" className="flex flex-col gap-1">
            {items.filter((item) => !item.isSecondary).map(link)}
            {secondary.length > 0 && <div className="mt-2 flex flex-col gap-1 border-t border-garis-kontrol/60 pt-3">{secondary.map(link)}</div>}
        </nav>
    );
}

/**
 * Menu samping (≥1024px): logo, tombol "Baru", navigasi per peran, dan folder penugasan yang sedang dibuka.
 */
export default function BilahSamping({ tree, pageActions }) {
    const { props, url } = usePage();
    const items = navigationFor(props.auth);

    return (
        <aside className="sticky top-0 flex h-dvh w-samping shrink-0 flex-col gap-5 overflow-y-auto [scrollbar-color:var(--color-garis-kontrol)_transparent] [scrollbar-width:thin] px-3 pt-4 pb-6 max-lg:hidden print:hidden">
            <Link href="/dasbor" className="flex items-center gap-3 rounded-kontrol px-2 py-1 text-teks">
                <Logo />
                <span className="flex flex-col">
                    <span className="text-isi-besar leading-tight font-bold">Folder Kerja SPI</span>
                    <span className="text-chip text-teks-3">Yayasan Vidatra</span>
                </span>
            </Link>
            <MenuBaru pageActions={pageActions} />
            <NavigationLinks items={items} current={activeItem(items, url)} tree={tree} />
        </aside>
    );
}
