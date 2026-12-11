import { Head, Link } from '@inertiajs/react';
import Badge from '../../components/Badge';
import { buttonClass } from '../../components/Button';
import Card from '../../components/Card';
import DataTable, { CardRow } from '../../components/DataTable';
import EmptyState from '../../components/EmptyState';
import Ikon from '../../components/Ikon';
import PageHeader from '../../components/PageHeader';
import { requestLabel } from '../../components/requestNumber';
import AppLayout from '../../layouts/AppLayout';

function StatusCell({ documentRequest }) {
    return (
        <span className="flex flex-wrap items-center gap-2">
            {documentRequest.status_label}
            {documentRequest.overdue_count > 0 && (
                <Badge tone="bahaya" size="md">
                    {documentRequest.overdue_count} terlambat
                </Badge>
            )}
        </span>
    );
}

/**
 * H-07 Permintaan Dokumen (SPI) untuk satu penugasan (US-15, US-18).
 */
export default function Index({ assignment, documentRequests, can }) {
    const requestUrl = (documentRequest) => `/penugasan/${assignment.id}/permintaan/${documentRequest.id}`;

    return (
        <AppLayout rapat>
            <Head title={`Permintaan dokumen · ${assignment.code}`} />
            <PageHeader
                breadcrumb={[{ label: 'Penugasan', href: '/penugasan' }, { label: assignment.code, href: `/penugasan/${assignment.id}` }, { label: 'Permintaan dokumen' }]}
                title="Permintaan dokumen"
                actions={
                    can.create && (
                        <Link href={`/penugasan/${assignment.id}/permintaan/buat`} className={buttonClass()}>
                            <Ikon name="tambah" />
                            Buat permintaan
                        </Link>
                    )
                }
            />

            {documentRequests.length === 0 ? (
                <EmptyState icon="dokumen" description="Belum ada permintaan dokumen di penugasan ini." />
            ) : (
                <Card>
                    <DataTable
                        rows={documentRequests}
                        columns={[
                            {
                                header: 'No.',
                                rowHeader: true,
                                cell: (documentRequest) => (
                                    <Link href={requestUrl(documentRequest)} className="tautan">
                                        {requestLabel(documentRequest.number)}
                                    </Link>
                                ),
                            },
                            { header: 'Unit', cell: (documentRequest) => documentRequest.unit },
                            { header: 'Tenggat', className: 'whitespace-nowrap', cell: (documentRequest) => documentRequest.due_date },
                            { header: 'Diterima', cell: (documentRequest) => `${documentRequest.accepted_count} dari ${documentRequest.item_count}` },
                            { header: 'Status', cell: (documentRequest) => <StatusCell documentRequest={documentRequest} /> },
                        ]}
                        card={(documentRequest) => (
                            <CardRow
                                href={requestUrl(documentRequest)}
                                title={requestLabel(documentRequest.number)}
                                meta={`${documentRequest.unit} · tenggat ${documentRequest.due_date} · diterima ${documentRequest.accepted_count} dari ${documentRequest.item_count}`}
                            >
                                <StatusCell documentRequest={documentRequest} />
                            </CardRow>
                        )}
                    />
                </Card>
            )}
        </AppLayout>
    );
}
