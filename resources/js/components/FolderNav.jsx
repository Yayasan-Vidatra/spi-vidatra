import { Link, router } from '@inertiajs/react';
import { Select } from './Field';
import Ikon from './Ikon';

/**
 * Navigasi folder: panel di kiri pada ≥768px, <select> di bawah 768px. Item: `{ id, label, href, depth, aside }`;
 * `visit` adalah opsi kunjungan Inertia yang sama untuk tautan dan select (misalnya `only` dan `preserveScroll`).
 */
export default function FolderNav({ items, activeId, visit = {}, label = 'Folder' }) {
    return (
        <>
            <nav aria-label={label} className="flex min-w-0 flex-[1_1_240px] flex-col rounded-kartu border border-garis bg-permukaan p-3 text-isi max-md:hidden md:max-w-[280px]">
                <div className="px-2.5 py-2 text-ket font-semibold text-teks-3">{label}</div>
                {items.map((item) => {
                    const isActive = item.id === activeId;

                    return (
                        <Link
                            key={item.id}
                            href={item.href}
                            {...visit}
                            aria-current={isActive ? 'true' : undefined}
                            style={item.depth > 0 ? { paddingLeft: 10 + item.depth * 26 } : undefined}
                            className={`flex items-center gap-2.5 rounded-kontrol p-2.5 break-words ${
                                isActive ? 'bg-aksen-tint font-medium text-aksen-tua' : `${item.depth > 0 ? 'text-teks-2' : 'text-netral'} hover:bg-netral-latar`
                            }`}
                        >
                            {item.depth === 0 && <Ikon name="folder" />}
                            <span className="min-w-0">{item.label}</span>
                            {item.aside && <span className="ml-auto shrink-0 text-chip">{item.aside}</span>}
                        </Link>
                    );
                })}
            </nav>

            <label className="flex w-full basis-full flex-col gap-1.5 text-isi font-medium md:hidden">
                {label}
                <Select
                    besar
                    value={activeId ?? ''}
                    onChange={(event) => {
                        const item = items.find((entry) => String(entry.id) === event.target.value);

                        if (item) {
                            router.visit(item.href, visit);
                        }
                    }}
                >
                    {activeId === null || activeId === undefined ? (
                        <option value="" disabled>
                            Pilih folder
                        </option>
                    ) : null}
                    {items.map((item) => (
                        <option key={item.id} value={item.id}>
                            {`${'  '.repeat(item.depth)}${item.label}${item.asideText ? ` (${item.asideText})` : ''}`}
                        </option>
                    ))}
                </Select>
            </label>
        </>
    );
}
