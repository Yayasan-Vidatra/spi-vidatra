import { Form, Head } from '@inertiajs/react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import { formatDateTime } from '../../components/fileFormat';
import PageHeader from '../../components/PageHeader';
import RequestItemCard from '../../components/RequestItemCard';
import ScanStatusBadge from '../../components/ScanStatusBadge';
import { requestLabel } from '../../components/requestNumber';
import AppLayout from '../../layouts/AppLayout';

function SlotUpload({ documentRequestId, item, maxSizeMb }) {
    return (
        <Form action={`/permintaan-unit/${documentRequestId}/slot/${item.id}`} method="post" resetOnSuccess className="flex flex-col gap-2 border-t border-garis-dalam pt-4">
            {({ errors, processing, progress }) => (
                <>
                    <div className="flex flex-wrap items-center gap-3">
                        <input
                            type="file"
                            name="file"
                            accept={item.accept}
                            aria-label={`Berkas untuk ${item.name}`}
                            className="min-w-0 max-w-full text-isi file:mr-3 file:h-10 file:cursor-pointer file:rounded-kontrol file:border file:border-garis-kontrol file:bg-permukaan file:px-3.5 file:text-isi file:font-medium hover:file:bg-netral-latar"
                        />
                        <Button type="submit" size="sm" full disabled={processing}>
                            {item.versions.length > 0 ? 'Unggah versi baru' : 'Unggah'}
                        </Button>
                        {progress && <span className="text-ket text-teks-3">{progress.percentage}%</span>}
                    </div>
                    <p className="text-ket text-teks-3">
                        Format: {item.formats.join(', ')} · Maksimal {maxSizeMb} MB
                    </p>
                    {errors.file && <Alert>{errors.file}</Alert>}
                </>
            )}
        </Form>
    );
}

/**
 * H-08 detail permintaan (US-16): slot unggah, status, catatan, dan versi yang sudah diunggah unit.
 */
export default function Show({ documentRequest, items, maxSizeMb }) {
    return (
        <AppLayout rapat>
            <Head title={requestLabel(documentRequest.number)} />
            <PageHeader
                breadcrumb={[{ label: 'Permintaan untuk Unit', href: '/permintaan-unit' }, { label: requestLabel(documentRequest.number) }]}
                title={requestLabel(documentRequest.number)}
                description={
                    <>
                        {documentRequest.unit} · Dari {documentRequest.creator} · Dibuat {documentRequest.created_at} · Tenggat {documentRequest.due_date} pukul 23.59 WITA
                        {documentRequest.is_past_due && (
                            <>
                                {' '}
                                <span className="font-medium text-bahaya">(sudah lewat)</span>
                            </>
                        )}
                    </>
                }
            />

            <ul className="flex flex-col gap-4">
                {items.map((item) => (
                    <RequestItemCard key={item.id} item={item} aside={item.is_submitted_late && <span className="text-ket text-bahaya">Diunggah terlambat</span>}>
                        {item.system_note && (
                            <Alert role="note" className="text-isi">
                                <span className="font-medium">Catatan sistem:</span> {item.system_note}
                            </Alert>
                        )}
                        {item.reviewer_note && (
                            <Alert tone="peringatan" role="note" className="text-isi">
                                <span className="font-medium">Catatan auditor:</span> {item.reviewer_note}
                            </Alert>
                        )}

                        {item.versions.length > 0 && (
                            <ul className="flex flex-col gap-2 text-isi">
                                {item.versions.map((version) => (
                                    <li key={version.id} className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">v{version.number}</span>
                                        <span className="text-teks-2">
                                            {version.uploader} · {formatDateTime(version.uploaded_at)}
                                        </span>
                                        <ScanStatusBadge value={version.scan_status} label={version.scan_status_label} />
                                        {version.download_url && (
                                            <a href={version.download_url} className="tautan font-medium">
                                                Unduh
                                            </a>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}

                        {item.is_locked && <p className="text-isi text-teks-2">Dokumen sudah diterima SPI dan tidak bisa diunggah ulang.</p>}
                        {item.can_upload && <SlotUpload documentRequestId={documentRequest.id} item={item} maxSizeMb={maxSizeMb} />}
                    </RequestItemCard>
                ))}
            </ul>
        </AppLayout>
    );
}
