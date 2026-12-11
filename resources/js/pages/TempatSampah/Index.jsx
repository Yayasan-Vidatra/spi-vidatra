import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import Button from '../../components/Button';
import Card from '../../components/Card';
import ClassificationBadge from '../../components/ClassificationBadge';
import DataTable, { CardRow } from '../../components/DataTable';
import EmptyState from '../../components/EmptyState';
import Field, { Textarea } from '../../components/Field';
import { formatDateTime } from '../../components/fileFormat';
import Modal from '../../components/Modal';
import PageHeader from '../../components/PageHeader';
import Pagination from '../../components/Pagination';
import AppLayout from '../../layouts/AppLayout';

function TrashActions({ file }) {
    const [isConfirmingPurge, setIsConfirmingPurge] = useState(false);
    const close = () => setIsConfirmingPurge(false);

    if (!file.can.restore && !file.can.forceDelete) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
            {file.can.restore && (
                <Form action={`/tempat-sampah/${file.id}/pulihkan`} method="post">
                    {({ processing }) => (
                        <button type="submit" disabled={processing} className="tautan min-h-8 cursor-pointer text-isi font-medium">
                            Pulihkan
                        </button>
                    )}
                </Form>
            )}
            {file.can.forceDelete && file.can.purgeRequestPending && <span className="text-ket text-teks-2">Pengajuan hapus permanen menunggu persetujuan Dewan Pengawas</span>}
            {file.can.forceDelete && !file.can.purgeRequestPending && (
                <>
                    <button type="button" onClick={() => setIsConfirmingPurge(true)} className="min-h-8 cursor-pointer text-isi font-medium text-bahaya hover:underline">
                        Ajukan hapus permanen
                    </button>
                    <Modal open={isConfirmingPurge} onClose={close} title="Ajukan hapus permanen">
                        <Form action={`/tempat-sampah/${file.id}`} method="delete" className="flex flex-col gap-4" onSuccess={close}>
                            {({ errors, processing }) => (
                                <>
                                    <Field
                                        label="Alasan hapus permanen (wajib). Isi dan semua versinya dihapus setelah disetujui Dewan Pengawas dan tidak bisa dikembalikan."
                                        error={errors.reason}
                                    >
                                        <Textarea name="reason" rows={3} maxLength={500} />
                                    </Field>
                                    <div className="flex flex-wrap gap-2">
                                        <Button type="submit" variant="danger-outline" disabled={processing}>
                                            Kirim pengajuan
                                        </Button>
                                        <Button variant="secondary" onClick={close}>
                                            Batal
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </Modal>
                </>
            )}
        </div>
    );
}

function DeletedInfo({ file }) {
    return (
        <>
            Dihapus {file.deleted_by ? `oleh ${file.deleted_by} ` : ''}
            {formatDateTime(file.deleted_at)} ·{' '}
            {file.is_ready_for_purge ? <span className="font-medium text-bahaya">Siap dihapus permanen</span> : `siap dihapus permanen mulai ${formatDateTime(file.ready_for_purge_at)}`}
            {file.is_in_closed_assignment && ' · penugasan ditutup'}
        </>
    );
}

const locationOf = (file) => `${file.assignment_code ? `${file.assignment_code} · ` : ''}${file.folder}`;

function FileName({ file }) {
    return (
        <span className="flex flex-wrap items-center gap-2">
            <span className="break-all">{file.name}</span>
            <ClassificationBadge value={file.classification} label={file.classification_label} />
            {file.version_number && <span className="text-ket font-normal text-teks-3">v{file.version_number}</span>}
        </span>
    );
}

export default function Index({ files, retentionDays }) {
    return (
        <AppLayout>
            <Head title="Tempat Sampah" />
            <PageHeader
                title="Tempat Sampah"
                description={`Kepala SPI dan Dewan Pengawas bisa memulihkan berkas terhapus. Setelah ${retentionDays} hari berkas berstatus siap dihapus permanen dan baru saat itu Kepala SPI atau Dewan Pengawas bisa mengajukan hapus permanen, yang berlaku setelah disetujui anggota Dewan Pengawas lain; tidak ada penghapusan otomatis. Berkas dari penugasan yang ditutup tetap di sini sampai penugasan dibuka kembali.`}
            />

            <Card>
                {files.data.length === 0 ? (
                    <EmptyState inset description="Tempat Sampah kosong." />
                ) : (
                    <DataTable
                        density="sedang"
                        rows={files.data}
                        columns={[
                            { header: 'Nama', width: '30%', rowHeader: true, cell: (file) => <FileName file={file} /> },
                            { header: 'Lokasi', width: '22%', cell: locationOf },
                            { header: 'Dihapus', width: '28%', className: 'text-ket text-teks-2', cell: (file) => <DeletedInfo file={file} /> },
                            { header: 'Aksi', width: '20%', cell: (file) => <TrashActions file={file} /> },
                        ]}
                        card={(file) => (
                            <CardRow title={<FileName file={file} />} meta={locationOf(file)}>
                                <span className="text-ket text-teks-3">
                                    <DeletedInfo file={file} />
                                </span>
                                <TrashActions file={file} />
                            </CardRow>
                        )}
                    />
                )}
                <Pagination paginator={files} />
            </Card>
        </AppLayout>
    );
}
