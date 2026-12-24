import { Head, Link } from '@inertiajs/react';
import Card from '../../components/Card';
import ClassificationBadge from '../../components/ClassificationBadge';
import EmptyState from '../../components/EmptyState';
import { formatDate } from '../../components/fileFormat';
import Ikon from '../../components/Ikon';
import PageHeader from '../../components/PageHeader';
import AppLayout from '../../layouts/AppLayout';

/**
 * H-10 Dibagikan kepada Saya (US-19, US-21): folder dan berkas yang sedang dibagikan, sampai tanggal kedaluwarsanya.
 * Penerima di luar tim SPI membuka berkasnya dalam mode baca saja ber-watermark.
 */
export default function Index({ shares }) {
    return (
        <AppLayout>
            <Head title="Dibagikan kepada Saya" />
            <PageHeader title="Dibagikan kepada Saya" description="Akses berakhir otomatis setelah tanggal kedaluwarsa." />

            {shares.length === 0 ? (
                <EmptyState icon="folder" description="Belum ada folder atau berkas yang dibagikan kepada Anda." />
            ) : (
                <Card as="ul" className="divide-y divide-garis-dalam">
                    {shares.map((share) => (
                        <li key={share.id} className="flex flex-col gap-2 px-6 py-4 text-isi max-md:px-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-teks-3">
                                    <Ikon name={share.type === 'folder' ? 'folder' : 'dokumen'} />
                                </span>
                                {share.url ? (
                                    <Link href={share.url} className="tautan font-medium break-all">
                                        {share.name}
                                    </Link>
                                ) : (
                                    <span className="font-medium break-all">{share.name}</span>
                                )}
                                <span className="text-ket text-teks-3">{share.type === 'folder' ? 'Folder' : 'Berkas'}</span>
                                <ClassificationBadge value={share.classification} label={share.classification_label} />
                            </div>
                            <p className="text-ket text-teks-3">
                                {share.assignment_code && `${share.assignment_code} · `}
                                Hak {share.permission_label} · sampai {formatDate(share.expires_on)} · dibagikan {share.shared_by}
                            </p>
                            {share.files.length > 0 && (
                                <ul className="flex flex-col gap-1.5 border-l-2 border-garis-dalam pl-3">
                                    {share.files.map((file) => (
                                        <li key={file.id} className="flex flex-wrap items-center gap-x-2">
                                            {file.url ? (
                                                <Link href={file.url} className="tautan break-all">
                                                    {file.name}
                                                </Link>
                                            ) : (
                                                <span className="break-all">{file.name}</span>
                                            )}
                                            {file.note && <span className="text-ket text-teks-3">{file.note}</span>}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {share.type === 'folder' && share.url === null && share.files.length === 0 && (
                                <p className="text-ket text-teks-3">Folder ini belum berisi berkas yang bisa dibaca.</p>
                            )}
                        </li>
                    ))}
                </Card>
            )}
        </AppLayout>
    );
}
