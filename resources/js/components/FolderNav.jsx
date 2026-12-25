import { Link } from '@inertiajs/react';
import { FolderIkon } from './Penanda';

/**
 * Pilihan folder: kolom di kiri pada ≥1024px, dan deretan yang bisa digeser di bawahnya. Item: `{ id, label, href }`; `visit`
 * adalah opsi kunjungan Inertia (misalnya `only` dan `preserveState`).
 */
export default function FolderNav({ items, activeId, visit = {}, label = 'Folder' }) {
    return (
        <nav aria-label={label} className="flex shrink-0 gap-2 text-isi max-lg:overflow-x-auto max-lg:pb-1 lg:w-60 lg:flex-col">
            {items.map((item) => {
                const isActive = item.id === activeId;

                return (
                    <Link
                        key={item.id}
                        href={item.href}
                        {...visit}
                        aria-current={isActive ? 'true' : undefined}
                        className={`flex min-h-kontrol shrink-0 items-center gap-3 rounded-kontrol border-2 px-3.5 py-2 ${isActive ? 'border-aksen bg-permukaan-redup font-bold text-aksen-tua' : 'border-garis font-medium text-teks-2 hover:bg-permukaan-redup'}`}
                    >
                        <FolderIkon size={22} />
                        <span className="min-w-0 break-words">{item.label}</span>
                    </Link>
                );
            })}
        </nav>
    );
}
