import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import ClassificationBadge from '../../components/ClassificationBadge';
import { formatDateTime } from '../../components/fileFormat';
import Pagination from '../../components/Pagination';
import AppLayout from '../../layouts/AppLayout';

function TrashActions({ file }) {
    const [isConfirmingPurge, setIsConfirmingPurge] = useState(false);

    if (!file.can.restore && !file.can.forceDelete) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center gap-3">
            {file.can.restore && (
                <Form action={`/tempat-sampah/${file.id}/pulihkan`} method="post">
                    {({ processing }) => (
                        <button type="submit" disabled={processing} className="text-xs font-medium text-gray-700 underline">
                            Pulihkan
                        </button>
                    )}
                </Form>
            )}
            {file.can.forceDelete && file.can.purgeRequestPending && (
                <span className="text-xs text-gray-600">Pengajuan hapus permanen menunggu persetujuan Dewan Pengawas</span>
            )}
            {file.can.forceDelete &&
                !file.can.purgeRequestPending &&
                (isConfirmingPurge ? (
                    <Form action={`/tempat-sampah/${file.id}`} method="delete" className="w-full space-y-2" onSuccess={() => setIsConfirmingPurge(false)}>
                        {({ errors, processing }) => (
                            <>
                                <label className="block text-xs text-red-800">
                                    Alasan hapus permanen (wajib). Isi dan semua versinya dihapus setelah disetujui Dewan Pengawas dan tidak bisa
                                    dikembalikan.
                                    <textarea name="reason" rows={2} maxLength={500} className="mt-1 w-full rounded-md border px-2 py-1.5 text-sm text-gray-900" />
                                </label>
                                {errors.reason && <p className="text-xs text-red-600">{errors.reason}</p>}
                                <div className="flex gap-3">
                                    <button type="submit" disabled={processing} className="text-xs font-medium text-red-700 underline">
                                        Kirim pengajuan
                                    </button>
                                    <button type="button" onClick={() => setIsConfirmingPurge(false)} className="text-xs font-medium text-gray-600 underline">
                                        Batal
                                    </button>
                                </div>
                            </>
                        )}
                    </Form>
                ) : (
                    <button type="button" onClick={() => setIsConfirmingPurge(true)} className="text-xs font-medium text-red-700 underline">
                        Ajukan hapus permanen
                    </button>
                ))}
        </div>
    );
}

export default function Index({ files, retentionDays }) {
    return (
        <AppLayout>
            <Head title="Tempat Sampah" />
            <h1 className="text-2xl font-semibold">Tempat Sampah</h1>
            <p className="mt-1 text-sm text-gray-600">
                Kepala SPI dan Dewan Pengawas bisa memulihkan berkas terhapus. Setelah {retentionDays} hari berkas berstatus siap dihapus permanen
                dan baru saat itu Kepala SPI atau Dewan Pengawas bisa mengajukan hapus permanen, yang berlaku setelah disetujui anggota Dewan Pengawas lain; tidak ada penghapusan otomatis. Berkas dari penugasan yang ditutup tetap di sini sampai penugasan dibuka
                kembali.
            </p>

            <section className="mt-6 rounded-lg border bg-white p-4">
                {files.data.length === 0 ? (
                    <p className="text-sm text-gray-500">Tempat Sampah kosong.</p>
                ) : (
                    <ul className="divide-y">
                        {files.data.map((file) => (
                            <li key={file.id} className="py-3 text-sm">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="break-all font-medium">{file.name}</span>
                                    <ClassificationBadge value={file.classification} label={file.classification_label} />
                                    {file.version_number && <span className="text-xs text-gray-500">v{file.version_number}</span>}
                                </div>
                                <p className="mt-1 text-gray-600">
                                    {file.assignment_code ? `${file.assignment_code} · ` : ''}
                                    {file.folder}
                                </p>
                                <p className="mt-1 text-xs text-gray-500">
                                    Dihapus {file.deleted_by ? `oleh ${file.deleted_by} ` : ''}
                                    {formatDateTime(file.deleted_at)} ·{' '}
                                    {file.is_ready_for_purge ? (
                                        <span className="font-medium text-red-700">Siap dihapus permanen</span>
                                    ) : (
                                        `siap dihapus permanen mulai ${formatDateTime(file.ready_for_purge_at)}`
                                    )}
                                    {file.is_in_closed_assignment && ' · penugasan ditutup'}
                                </p>
                                <div className="mt-2">
                                    <TrashActions file={file} />
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination paginator={files} />
            </section>
        </AppLayout>
    );
}
