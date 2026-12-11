import { Head, Link } from '@inertiajs/react';
import Badge from '../../components/Badge';
import Card from '../../components/Card';
import DataTable, { CardRow } from '../../components/DataTable';
import EmptyState from '../../components/EmptyState';
import PageHeader from '../../components/PageHeader';
import { requestLabel } from '../../components/requestNumber';
import AppLayout from '../../layouts/AppLayout';

function DueDate({ documentRequest }) {
    return (
        <>
            {documentRequest.due_date}
            {documentRequest.is_past_due && (
                <>
                    {' '}
                    <span className="font-medium text-bahaya">(sudah lewat)</span>
                </>
            )}
        </>
    );
}

function Progress({ documentRequest }) {
    return (
        <span className="flex flex-wrap items-center gap-2">
            {documentRequest.pending_count === 0
                ? 'Semua dokumen sudah diunggah'
                : `${documentRequest.pending_count} dari ${documentRequest.item_count} dokumen belum diunggah`}
            {documentRequest.overdue_count > 0 && (
                <Badge tone="bahaya" size="md">
                    {documentRequest.overdue_count} terlambat
                </Badge>
            )}
        </span>
    );
}

/**
 * H-08 Permintaan untuk Unit Saya (US-16): hanya permintaan untuk unit PIC.
 */
export default function Index({ unit, documentRequests }) {
    const requestUrl = (documentRequest) => `/permintaan-unit/${documentRequest.id}`;

    return (
        <AppLayout>
            <Head title="Permintaan untuk unit" />
            <PageHeader title={`Permintaan untuk ${unit}`} description="Dokumen yang diminta SPI dari unit Anda. Unggah berkas langsung ke setiap slot." />

            {documentRequests.length === 0 ? (
                <EmptyState icon="dokumen" description="Belum ada permintaan dokumen untuk unit Anda." />
            ) : (
                <Card>
                    <DataTable
                        rows={documentRequests}
                        columns={[
                            {
                                header: 'Permintaan',
                                rowHeader: true,
                                cell: (documentRequest) => (
                                    <>
                                        <Link href={requestUrl(documentRequest)} className="tautan">
                                            {requestLabel(documentRequest.number)}
                                        </Link>
                                        <div className="mt-0.5 text-ket font-normal text-teks-3">Dibuat {documentRequest.created_at}</div>
                                    </>
                                ),
                            },
                            { header: 'Tenggat', cell: (documentRequest) => <DueDate documentRequest={documentRequest} /> },
                            { header: 'Dokumen', cell: (documentRequest) => <Progress documentRequest={documentRequest} /> },
                            { header: 'Status', className: 'text-teks-2', cell: (documentRequest) => documentRequest.status_label },
                        ]}
                        card={(documentRequest) => (
                            <CardRow
                                href={requestUrl(documentRequest)}
                                title={requestLabel(documentRequest.number)}
                                meta={
                                    <>
                                        Dibuat {documentRequest.created_at} · Tenggat <DueDate documentRequest={documentRequest} /> · {documentRequest.status_label}
                                    </>
                                }
                            >
                                <span className="text-ket text-teks-2">
                                    <Progress documentRequest={documentRequest} />
                                </span>
                            </CardRow>
                        )}
                    />
                </Card>
            )}
        </AppLayout>
    );
}
