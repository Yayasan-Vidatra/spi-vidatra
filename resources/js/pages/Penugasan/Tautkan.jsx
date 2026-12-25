import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import Button, { buttonClass } from '../../components/Button';
import Card from '../../components/Card';
import EmptyState from '../../components/EmptyState';
import Field, { Input, Select } from '../../components/Field';
import { formatDateTime } from '../../components/fileFormat';
import PageHeader from '../../components/PageHeader';
import Pagination from '../../components/Pagination';
import AppLayout from '../../layouts/AppLayout';

/**
 * Tautkan dokumen unit yang sudah Diterima ke folder penugasan (US-51): bisa memilih banyak dari beberapa unit dan permintaan.
 * Pilihan tetap tersimpan saat saringan atau halamannya berganti.
 */
export default function Tautkan({ assignment, folder, items, units, filters, maxItems }) {
    const [query, setQuery] = useState(filters.q ?? '');
    const [unit, setUnit] = useState(filters.unit ?? '');
    const form = useForm({ items: [] });
    const selected = form.data.items;
    const folderUrl = `/penugasan/${assignment.id}?folder=${folder.id}`;
    const pageUrl = `/penugasan/${assignment.id}/folder/${folder.id}/tautkan`;
    const isFiltered = filters.q !== null || filters.unit !== null;

    const visit = (params) => router.get(pageUrl, Object.fromEntries(Object.entries(params).filter(([, value]) => value !== '' && value !== null)), { preserveState: true, preserveScroll: true });
    const search = (event) => {
        event.preventDefault();
        visit({ q: query, unit });
    };
    const reset = () => {
        setQuery('');
        setUnit('');
        visit({});
    };
    const toggle = (id) => form.setData('items', selected.includes(id) ? selected.filter((entry) => entry !== id) : [...selected, id]);
    const submit = () => form.post(`/penugasan/${assignment.id}/folder/${folder.id}/tautan`, { preserveScroll: true });
    const error = Object.values(form.errors)[0];

    return (
        <AppLayout rapat>
            <Head title={`Ambil dokumen unit · ${folder.name}`} />
            <PageHeader
                breadcrumb={[
                    { label: 'Penugasan', href: '/penugasan' },
                    { label: assignment.code, href: `/penugasan/${assignment.id}` },
                    { label: folder.name, href: folderUrl },
                    { label: 'Ambil dokumen unit' },
                ]}
                title="Ambil dokumen unit"
                description="Pilih dokumen unit yang sudah Diterima. Berkasnya tidak disalin, dan folder ini tetap memakai versi yang Anda pilih sekarang."
            />

            <Card>
                <form onSubmit={search} className="grid gap-3 border-b border-garis-dalam px-6 py-4 max-md:px-4 md:grid-cols-[1fr_260px_auto] md:items-end">
                    <Field kecil label="Cari dokumen atau permintaan">
                        <Input type="search" maxLength={100} value={query} onChange={(event) => setQuery(event.target.value)} />
                    </Field>
                    <Field kecil label="Unit">
                        <Select
                            value={unit}
                            onChange={(event) => {
                                setUnit(event.target.value);
                                visit({ q: query, unit: event.target.value });
                            }}
                        >
                            <option value="">Semua unit</option>
                            {units.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <div className="flex gap-2">
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                        {isFiltered && (
                            <Button variant="secondary" onClick={reset}>
                                Hapus saringan
                            </Button>
                        )}
                    </div>
                </form>

                {items.data.length === 0 ? (
                    <EmptyState
                        inset
                        icon="dokumen"
                        description={isFiltered ? 'Tidak ada dokumen Diterima yang cocok.' : 'Belum ada dokumen unit yang Diterima. Periksa dulu unggahan unit di Permintaan Dokumen.'}
                    >
                        {!isFiltered && (
                            <Link href="/permintaan-dokumen" className={buttonClass({ size: 'sm', variant: 'secondary' })}>
                                Buka Permintaan Dokumen
                            </Link>
                        )}
                    </EmptyState>
                ) : (
                    <ul className="divide-y divide-garis-dalam">
                        {items.data.map((item) => (
                            <li key={item.id}>
                                <label className={`flex items-start gap-3 px-6 py-3.5 max-md:px-4 ${item.is_linked ? 'text-teks-3' : 'cursor-pointer hover:bg-permukaan-redup'}`}>
                                    <input
                                        type="checkbox"
                                        className="mt-1 size-4 shrink-0 accent-aksen"
                                        checked={item.is_linked || selected.includes(item.id)}
                                        disabled={item.is_linked}
                                        onChange={() => toggle(item.id)}
                                    />
                                    <span className="flex min-w-0 flex-col gap-0.5">
                                        <span className="text-isi font-medium break-words">{item.name}</span>
                                        <span className="text-ket break-words text-teks-3">
                                            {item.unit} · {item.division} · versi {item.version_number}
                                        </span>
                                        <span className="text-ket break-words text-teks-3">
                                            {item.request} · diterima {formatDateTime(item.accepted_at)}
                                            {item.is_linked && ' · sudah ada di folder ini'}
                                        </span>
                                    </span>
                                </label>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination paginator={items} preserveState />
            </Card>

            <div className="sticky bottom-0 z-10 -mx-1 flex flex-col gap-3 border-t border-garis bg-permukaan px-1 py-3 max-lg:bottom-[calc(var(--spacing-nav-hp)+env(safe-area-inset-bottom))]">
                {error && <Alert>{error}</Alert>}
                <div className="flex flex-wrap items-center gap-3">
                    <Button disabled={selected.length === 0 || selected.length > maxItems || form.processing} onClick={submit}>
                        {selected.length === 0 ? 'Tambahkan' : `Tambahkan ${selected.length} dokumen`}
                    </Button>
                    <Link href={folderUrl} className={buttonClass({ variant: 'secondary' })}>
                        Batal
                    </Link>
                    <span role="status" className="text-isi text-teks-2">
                        {selected.length > maxItems ? `Maksimal ${maxItems} dokumen sekaligus.` : `${selected.length} dipilih untuk ${folder.name}`}
                    </span>
                </div>
            </div>
        </AppLayout>
    );
}
