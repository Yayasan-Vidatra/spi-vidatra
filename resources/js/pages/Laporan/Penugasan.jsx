import { Head, Link } from '@inertiajs/react';
import Badge from '../../components/Badge';
import Card from '../../components/Card';
import DataTable, { CardRow } from '../../components/DataTable';
import EmptyState from '../../components/EmptyState';
import { formatDate } from '../../components/fileFormat';
import PageHeader from '../../components/PageHeader';
import { UnitBadge } from '../../components/Penanda';
import AppLayout from '../../layouts/AppLayout';

const reportUrl = (assignment) => `/penugasan/${assignment.id}/laporan`;

function Status({ assignment }) {
    return (
        <Badge size="md" tone={assignment.status === 'ditutup' ? 'netral' : 'sukses'}>
            {assignment.status_label}
        </Badge>
    );
}

/**
 * Daftar laporan penugasan untuk Pengurus Yayasan (US-59, US-60). Laporan permintaan dibuka dari Permintaan Dokumen.
 */
export default function Penugasan({ assignments }) {
    return (
        <AppLayout rapat>
            <Head title="Laporan Penugasan" />
            <PageHeader title="Laporan Penugasan" description="Pilih penugasan untuk membaca laporannya. Laporan permintaan dokumen ada di halaman permintaannya." />
            {assignments.length === 0 ? (
                <EmptyState icon="dokumen" description="Belum ada penugasan." />
            ) : (
                <Card>
                    <DataTable
                        caption="Laporan penugasan"
                        rows={assignments}
                        columns={[
                            {
                                header: 'Penugasan',
                                width: '46%',
                                rowHeader: true,
                                cell: (assignment) => (
                                    <span className="flex flex-col gap-0.5">
                                        <Link href={reportUrl(assignment)} className="tautan">
                                            {assignment.title}
                                        </Link>
                                        <span className="text-ket font-normal text-teks-3">{assignment.code}</span>
                                    </span>
                                ),
                            },
                            { header: 'Unit', cell: (assignment) => <UnitBadge unit={assignment.unit} /> },
                            { header: 'Mulai', className: 'whitespace-nowrap', cell: (assignment) => formatDate(assignment.start_date) },
                            { header: 'Status', cell: (assignment) => <Status assignment={assignment} /> },
                        ]}
                        card={(assignment) => (
                            <CardRow
                                href={reportUrl(assignment)}
                                title={assignment.title}
                                meta={`${assignment.code} · ${assignment.unit} · Mulai ${formatDate(assignment.start_date)}`}
                                aside={<Status assignment={assignment} />}
                            />
                        )}
                    />
                </Card>
            )}
        </AppLayout>
    );
}
