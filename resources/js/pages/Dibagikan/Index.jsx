import { Head, Link } from '@inertiajs/react';
import ClassificationBadge from '../../components/ClassificationBadge';
import EmptyState from '../../components/EmptyState';
import { formatDate } from '../../components/fileFormat';
import { ContentList, ContentRow, FileName } from '../../components/FolderContents';
import PageHeader from '../../components/PageHeader';
import { FileTile, FolderIkon } from '../../components/Penanda';
import AppLayout from '../../layouts/AppLayout';

/**
 * Berkas di dalam folder yang dibagikan, untuk penerima yang tidak bisa membuka foldernya.
 */
function SharedFiles({ files }) {
    return (
        <ul className="flex flex-col gap-1">
            {files.map((file) => (
                <li key={file.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-1 text-isi">
                    <FileTile name={file.name} size="kecil" />
                    {file.url ? (
                        <Link href={file.url} className="min-w-0 font-semibold [overflow-wrap:anywhere] text-teks hover:text-aksen-tua hover:underline">
                            {file.name}
                        </Link>
                    ) : (
                        <span className="min-w-0 font-semibold [overflow-wrap:anywhere]">{file.name}</span>
                    )}
                    {file.note && <span className="text-ket text-teks-3">{file.note}</span>}
                </li>
            ))}
        </ul>
    );
}

/**
 * Berkas yang dibagikan sendiri tampil sebagai satu baris: tautan dan keterangannya diambil dari berkas baca sajanya.
 */
function asRow(share) {
    const [file] = share.files;

    return share.type === 'folder' || !file ? share : { ...share, url: file.url ?? share.url, note: file.note, files: [] };
}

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
                <EmptyState inset icon="bagikan" description="Belum ada folder atau berkas yang dibagikan kepada Anda." />
            ) : (
                <ContentList sourceLabel="Dibagikan oleh" dateLabel="Sampai">
                    {shares.map(asRow).map((share) => (
                        <ContentRow
                            key={share.id}
                            icon={share.type === 'folder' ? <FolderIkon size={36} /> : <FileTile name={share.name} />}
                            title={<FileName file={share} className="text-isi-besar" />}
                            meta={[share.type === 'folder' ? 'Folder' : 'Berkas', `Hak ${share.permission_label}`, share.assignment_code, share.note].filter(Boolean).join(' · ')}
                            badges={share.classification === 'rahasia' && <ClassificationBadge value={share.classification} label={share.classification_label} />}
                            source={share.shared_by}
                            date={formatDate(share.expires_on)}
                        >
                            {share.files.length > 0 && <SharedFiles files={share.files} />}
                            {share.type === 'folder' && share.url === null && share.files.length === 0 && (
                                <p className="text-ket text-teks-3">Folder ini belum berisi berkas yang bisa dibaca.</p>
                            )}
                        </ContentRow>
                    ))}
                </ContentList>
            )}
        </AppLayout>
    );
}
