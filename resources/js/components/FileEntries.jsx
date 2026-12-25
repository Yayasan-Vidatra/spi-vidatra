import { Link } from '@inertiajs/react';
import { RowMenu } from './ActionMenu';
import Button, { buttonClass } from './Button';
import ClassificationBadge from './ClassificationBadge';
import EncryptionStatusBadge from './EncryptionStatusBadge';
import { formatBytes, formatDateTime, formatDay } from './fileFormat';
import { ContentRow, DialogForm, FileDetails, FileName } from './FolderContents';
import { FileTile } from './Penanda';
import ScanStatusBadge from './ScanStatusBadge';

/**
 * Baris, rincian, dan konfirmasi hapus untuk berkas di folder penugasan (H-05) dan Regulasi dan Templat, dari data
 * FolderFileList. `onAction(type, file)` membuka dialog halaman.
 */
export function FileRow({ item: file, isSelected, onAction, onSelect }) {
    return (
        <ContentRow
            icon={<FileTile name={file.name} />}
            title={<FileName file={{ ...file, url: `/berkas/${file.id}` }} className="text-isi-besar" />}
            meta={`v${file.version_number} · ${formatBytes(file.size)}${file.provenance ? ` · ${file.provenance}` : ''}`}
            badges={
                <>
                    {file.classification === 'rahasia' && <ClassificationBadge value={file.classification} label={file.classification_label} />}
                    {file.scan_status !== 'bersih' && <ScanStatusBadge value={file.scan_status} label={file.scan_status_label} />}
                    <EncryptionStatusBadge value={file.encryption_status} label={file.encryption_status_label} />
                </>
            }
            source={file.uploader}
            date={formatDay(file.uploaded_at)}
            menu={
                <RowMenu
                    name={file.name}
                    actions={[
                        { label: 'Rincian', icon: 'dokumen', onClick: onSelect },
                        file.can.delete && { label: 'Hapus', icon: 'sampah', danger: true, onClick: () => onAction('delete-file', file) },
                    ]}
                />
            }
            isSelected={isSelected}
            onSelect={onSelect}
        />
    );
}

export function FileEntryDetails({ file, onAction }) {
    return (
        <FileDetails
            file={file}
            facts={[
                ['Diunggah', `${file.uploader}, ${formatDateTime(file.uploaded_at)}`],
                ['Asal', file.provenance],
                ['Versi', `Versi ${file.version_number}`],
                ['Ukuran', formatBytes(file.size)],
                ['Label', file.classification_label],
                ['Antivirus', file.scan_status_label],
            ]}
            actions={
                <>
                    <Link href={`/berkas/${file.id}`} className={buttonClass()}>
                        Buka
                    </Link>
                    {file.can.delete && (
                        <Button variant="danger-outline" aria-label={`Hapus ${file.name}`} onClick={() => onAction('delete-file', file)}>
                            Hapus
                        </Button>
                    )}
                </>
            }
        />
    );
}

export function DeleteFileForm({ file, onDone }) {
    return (
        <DialogForm action={`/berkas/${file.id}`} method="delete" submitLabel="Ya, hapus" danger onDone={onDone}>
            <p className="text-isi break-all text-teks-2">{file.name}</p>
            <p className="text-ket text-teks-3">Berkas masuk Tempat Sampah dan bisa dipulihkan Kepala SPI atau Dewan Pengawas.</p>
        </DialogForm>
    );
}
