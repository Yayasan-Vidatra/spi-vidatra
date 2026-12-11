import { Link } from '@inertiajs/react';
import Card, { CardHeader } from './Card';
import ClassificationBadge from './ClassificationBadge';
import DataTable, { CardRow } from './DataTable';
import Dropzone from './Dropzone';
import EmptyState from './EmptyState';
import EncryptionStatusBadge from './EncryptionStatusBadge';
import { formatBytes, formatDateTime } from './fileFormat';
import ScanStatusBadge from './ScanStatusBadge';
import SharePanel from './SharePanel';

function StatusBadges({ file }) {
    return (
        <div className="flex flex-wrap gap-1">
            <ScanStatusBadge value={file.scan_status} label={file.scan_status_label} />
            <EncryptionStatusBadge value={file.encryption_status} label={file.encryption_status_label} />
        </div>
    );
}

/**
 * Kartu satu folder: judul dan label, aksi folder, panel Bagikan, area unggah (US-09), dan tabel berkas. Dipakai di H-05
 * dan halaman folder umum. `badge` (label folder) di samping judul, `actions` di kanan judul, dan `panel` di bawahnya
 * (formulir aksi folder).
 */
export default function FolderFiles({ folder, uploadRules, badge, actions, panel }) {
    if (!folder) {
        return (
            <Card>
                <EmptyState inset icon="folder" description="Pilih folder untuk melihat berkasnya." />
            </Card>
        );
    }

    return (
        <Card>
            <CardHeader
                title={folder.name}
                badge={
                    <>
                        {badge}
                        {folder.is_locked && <span className="text-ket text-teks-3">Terkunci, baca saja</span>}
                    </>
                }
                actions={actions}
            />
            <div className="flex flex-col gap-4 px-6 pb-5 empty:hidden max-md:px-4 max-md:pb-4">
                {panel}
                <SharePanel key={folder.id} sharing={folder.sharing} />
                {folder.can.upload && <Dropzone uploadUrl={`/folder/${folder.id}/berkas`} rules={uploadRules} />}
            </div>

            {folder.files.length === 0 ? (
                <div className="border-t border-garis-dalam">
                    <EmptyState inset icon="dokumen" description="Belum ada berkas di folder ini." />
                </div>
            ) : (
                <DataTable
                    topBorder
                    density="sedang"
                    rows={folder.files}
                    columns={[
                        {
                            header: 'Nama',
                            width: '32%',
                            rowHeader: true,
                            cell: (file) => (
                                <>
                                    <Link href={`/berkas/${file.id}`} className="tautan break-all">
                                        {file.name}
                                    </Link>
                                    {file.provenance && <p className="mt-0.5 text-ket font-normal text-teks-3">{file.provenance}</p>}
                                </>
                            ),
                        },
                        { header: 'Versi', cell: (file) => `v${file.version_number}` },
                        { header: 'Ukuran', className: 'whitespace-nowrap', cell: (file) => formatBytes(file.size) },
                        { header: 'Label', cell: (file) => <ClassificationBadge value={file.classification} label={file.classification_label} /> },
                        { header: 'Status', cell: (file) => <StatusBadges file={file} /> },
                        {
                            header: 'Diunggah',
                            className: 'text-teks-2',
                            cell: (file) => (
                                <>
                                    {file.uploader}
                                    <span className="block text-ket whitespace-nowrap text-teks-3">{formatDateTime(file.uploaded_at)}</span>
                                </>
                            ),
                        },
                    ]}
                    card={(file) => (
                        <CardRow
                            href={`/berkas/${file.id}`}
                            title={<span className="break-all">{file.name}</span>}
                            meta={`v${file.version_number} · ${formatBytes(file.size)} · ${file.uploader} · ${formatDateTime(file.uploaded_at)}`}
                            aside={<StatusBadges file={file} />}
                        >
                            <ClassificationBadge value={file.classification} label={file.classification_label} />
                            {file.provenance && <span className="text-ket text-teks-3">{file.provenance}</span>}
                        </CardRow>
                    )}
                />
            )}
        </Card>
    );
}
