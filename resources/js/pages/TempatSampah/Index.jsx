import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { RowMenu } from '../../components/ActionMenu';
import Badge from '../../components/Badge';
import ClassificationBadge from '../../components/ClassificationBadge';
import EmptyState from '../../components/EmptyState';
import Field, { Textarea } from '../../components/Field';
import { formatDay } from '../../components/fileFormat';
import { ContentList, ContentRow, DialogForm, FileName } from '../../components/FolderContents';
import Modal from '../../components/Modal';
import PageHeader from '../../components/PageHeader';
import Pagination from '../../components/Pagination';
import { FileTile } from '../../components/Penanda';
import Penjelasan from '../../components/Penjelasan';
import AppLayout from '../../layouts/AppLayout';

function TrashRow({ file, onPurge }) {
    return (
        <ContentRow
            icon={<FileTile name={file.name} />}
            title={<FileName file={{ name: file.name }} className="text-isi-besar" />}
            meta={[file.assignment_code, file.folder, file.version_number && `v${file.version_number}`].filter(Boolean).join(' · ')}
            badges={
                <>
                    {file.classification === 'rahasia' && <ClassificationBadge value={file.classification} label={file.classification_label} />}
                    {file.is_ready_for_purge ? <Badge tone="bahaya">Siap dihapus permanen</Badge> : <Badge>Bisa dihapus permanen mulai {formatDay(file.ready_for_purge_at)}</Badge>}
                    {file.is_in_closed_assignment && <Badge>Penugasan ditutup</Badge>}
                    {file.can.forceDelete && file.can.purgeRequestPending && <Badge tone="peringatan">Menunggu persetujuan hapus permanen</Badge>}
                </>
            }
            source={file.deleted_by ?? '-'}
            date={formatDay(file.deleted_at)}
            menu={
                <RowMenu
                    name={file.name}
                    actions={[
                        file.can.restore && { label: 'Pulihkan', icon: 'pulihkan', onClick: () => router.post(`/tempat-sampah/${file.id}/pulihkan`) },
                        file.can.forceDelete && !file.can.purgeRequestPending && { label: 'Ajukan hapus permanen', icon: 'sampah', danger: true, onClick: () => onPurge(file) },
                    ]}
                />
            }
        />
    );
}

export default function Index({ files, retentionDays }) {
    const [purged, setPurged] = useState(null);
    const close = () => setPurged(null);

    return (
        <AppLayout>
            <Head title="Tempat Sampah" />
            <PageHeader title="Tempat Sampah" description="Berkas yang dihapus tersimpan di sini dan bisa dipulihkan Kepala SPI atau Dewan Pengawas. Tidak ada penghapusan otomatis." />
            <Penjelasan title="Kapan berkas bisa dihapus permanen?">
                <p>
                    Setelah {retentionDays} hari berkas berstatus siap dihapus permanen. Baru saat itu Kepala SPI atau Dewan Pengawas bisa mengajukannya, dan penghapusan berlaku setelah disetujui
                    anggota Dewan Pengawas lain.
                </p>
                <p>Berkas dari penugasan yang ditutup tetap di sini sampai penugasan dibuka kembali.</p>
            </Penjelasan>

            {files.data.length === 0 ? (
                <EmptyState inset icon="sampah" description="Tempat Sampah kosong." />
            ) : (
                <div>
                    <ContentList sourceLabel="Dihapus oleh" dateLabel="Dihapus">
                        {files.data.map((file) => (
                            <TrashRow key={file.id} file={file} onPurge={setPurged} />
                        ))}
                    </ContentList>
                    <Pagination paginator={files} />
                </div>
            )}

            <Modal open={purged !== null} onClose={close} title="Ajukan hapus permanen">
                {purged && (
                    <DialogForm action={`/tempat-sampah/${purged.id}`} method="delete" submitLabel="Kirim pengajuan" danger onDone={close}>
                        <p className="text-isi leading-normal break-words text-teks-2">
                            Isi {purged.name} dan semua versinya dihapus setelah disetujui Dewan Pengawas, dan tidak bisa dikembalikan.
                        </p>
                        <Field label="Alasan (wajib)">
                            <Textarea name="reason" rows={3} maxLength={500} />
                        </Field>
                    </DialogForm>
                )}
            </Modal>
        </AppLayout>
    );
}
