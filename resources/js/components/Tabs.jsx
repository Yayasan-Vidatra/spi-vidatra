import { Link } from '@inertiajs/react';

/**
 * Tab tersegmentasi (latar abu, tab aktif putih) atau bergaris bawah (garis aksen 2px). Item dengan `href` adalah
 * tautan halaman; tanpa `href`, tombol yang memanggil `onSelect(key)`.
 */
export default function Tabs({ items, active, onSelect, label, variant = 'segmented' }) {
    const isSegmented = variant === 'segmented';
    const itemClass = (isActive) =>
        isSegmented
            ? `flex h-9 cursor-pointer items-center rounded-tab px-3.5 text-isi whitespace-nowrap ${isActive ? 'bg-permukaan font-medium text-teks' : 'text-teks-2 hover:text-teks'}`
            : `-mb-px mr-5 flex max-md:mr-1.5 h-kontrol cursor-pointer items-center border-b-2 px-1 whitespace-nowrap ${isActive ? 'border-aksen text-teks' : 'border-transparent text-teks-2 hover:text-teks'}`;
    const containerClass = isSegmented
        ? 'inline-flex max-w-full gap-1 overflow-x-auto rounded-kontrol bg-netral-latar p-1'
        : 'flex gap-1 overflow-x-auto border-b border-garis text-isi font-medium';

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
