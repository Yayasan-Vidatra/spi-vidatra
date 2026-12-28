import { Head, Link } from '@inertiajs/react';
import Badge from '../../components/Badge';
import { buttonClass } from '../../components/Button';
import Card from '../../components/Card';
import DataTable, { CardRow } from '../../components/DataTable';
import EmptyState from '../../components/EmptyState';
import { formatDate } from '../../components/fileFormat';
import Ikon from '../../components/Ikon';
import PageHeader from '../../components/PageHeader';
import { FolderIkon, UnitBadge } from '../../components/Penanda';
import Tabs from '../../components/Tabs';
import AppLayout from '../../layouts/AppLayout';

const tabs = [
    { key: 'aktif', label: 'Aktif', href: '/penugasan' },
    { key: 'arsip', label: 'Arsip', href: '/penugasan?tab=arsip' },
];

function StatusBadge({ assignment }) {
    if (!assignment.closed_at) {
        return (
            <Badge tone="sukses" size="md">
                Aktif
            </Badge>
        );
    }

    return (
        <span className="flex flex-col items-start gap-1">
            <Badge size="md">Ditutup {formatDate(assignment.closed_at)}</Badge>
            {assignment.reopen_request_pending && <span className="text-ket text-peringatan">Pengajuan buka kembali menunggu persetujuan Dewan Pengawas.</span>}
        </span>
    );
}

export default function Index({ tab, assignments, can }) {
    return (
        <AppLayout>
            <Head title="Penugasan" />
            <PageHeader
                title="Penugasan"
                actions={
                    can.create && (
                        <Link href="/penugasan/buat" className={buttonClass()}>
                            <Ikon name="tambah" />
                            Buat penugasan
                        </Link>
                    )
                }
            />

            <Card>
                <div className="flex flex-wrap items-center gap-3 border-b border-garis-dalam px-6 py-4 max-md:px-4">
                    <Tabs label="Status penugasan" items={tabs} active={tab} />
                </div>

                {assignments.length === 0 ? (
                    <EmptyState inset icon="folder" description={tab === 'arsip' ? 'Belum ada penugasan yang ditutup.' : 'Belum ada penugasan aktif.'} />
                ) : (
                    <DataTable
                        rows={assignments}
                        columns={[
                            {
                                header: 'Penugasan',
                                width: '40%',
                                rowHeader: true,
                                cell: (assignment) => (
                                    <span className="flex items-center gap-3.5">
                                        <FolderIkon size={36} />
                                        <span className="flex min-w-0 flex-col gap-0.5">
                                            <Link href={`/penugasan/${assignment.id}`} className="text-isi-besar break-words text-teks hover:text-aksen-tua hover:underline">
                                                {assignment.title}
                                            </Link>
                                            <span className="text-ket font-normal break-words text-teks-3">{assignment.code}</span>
                                        </span>
                                    </span>
                                ),
                            },
                            { header: 'Unit', width: '10%', cell: (assignment) => <UnitBadge unit={assignment.unit} /> },
                            { header: 'Mulai', width: '14%', className: 'whitespace-nowrap text-teks-2', cell: (assignment) => formatDate(assignment.start_date) },
                            { header: 'Ketua tim', width: '18%', cell: (assignment) => assignment.team_lead ?? <span className="text-teks-3">Belum ditentukan</span> },
                            { header: 'Status', width: '18%', cell: (assignment) => <StatusBadge assignment={assignment} /> },
                        ]}
                        card={(assignment) => (
                            <CardRow
                                href={`/penugasan/${assignment.id}`}
                                title={
                                    <span className="flex items-center gap-2">
                                        <UnitBadge unit={assignment.unit} />
                                        <span className="min-w-0">{assignment.title}</span>
                                    </span>
                                }
                                meta={[assignment.code, assignment.team_lead && `ketua tim ${assignment.team_lead}`, `mulai ${formatDate(assignment.start_date)}`].filter(Boolean).join(' · ')}
                            >
                                <StatusBadge assignment={assignment} />
                            </CardRow>
                        )}
                    />
                )}

            </Card>
        </AppLayout>
    );
}
