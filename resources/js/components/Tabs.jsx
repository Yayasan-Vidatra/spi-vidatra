import { Link } from '@inertiajs/react';

/**
 * Tab tersegmentasi (latar abu, tab aktif putih) atau bergaris bawah (garis aksen 3px). Item dengan `href` adalah
 * tautan halaman; tanpa `href`, tombol yang memanggil `onSelect(key)`.
 */
export default function Tabs({ items, active, onSelect, label, variant = 'segmented' }) {
    const isSegmented = variant === 'segmented';
    const itemClass = (isActive) =>
        isSegmented
            ? `flex h-9 cursor-pointer items-center rounded-tab px-4 text-isi whitespace-nowrap ${isActive ? 'bg-permukaan font-bold text-aksen-tua' : 'text-teks-2 hover:text-teks'}`
            : `-mb-px mr-4 flex max-md:mr-1.5 h-12 cursor-pointer items-center border-b-[3px] px-1.5 whitespace-nowrap ${isActive ? 'border-aksen font-bold text-aksen-tua' : 'border-transparent text-teks-2 hover:text-teks'}`;
    const containerClass = isSegmented
        ? 'inline-flex max-w-full gap-1 overflow-x-auto rounded-full bg-netral-latar p-1'
        : 'flex gap-1 overflow-x-auto overflow-y-hidden border-b border-garis text-isi font-medium';

    if (items.every((item) => item.href)) {
        return (
            <nav aria-label={label} className={containerClass}>
                {items.map((item) => (
                    <Link key={item.key} href={item.href} aria-current={item.key === active ? 'page' : undefined} className={itemClass(item.key === active)} preserveScroll={item.preserveScroll}>
                        {item.label}
                    </Link>
                ))}
            </nav>
        );
    }

    return (
        <div role="tablist" aria-label={label} className={containerClass}>
            {items.map((item) => (
                <button key={item.key} type="button" role="tab" aria-selected={item.key === active} onClick={() => onSelect(item.key)} className={itemClass(item.key === active)}>
                    {item.label}
                </button>
            ))}
        </div>
    );
}
