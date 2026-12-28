import { Link } from '@inertiajs/react';
import DataTable, { CardRow } from './DataTable';
import DueDate from './DueDate';
import RequestProgress from './RequestProgress';

/**
 * Daftar permintaan dokumen dengan tenggat dan kemajuan: di menu Permintaan Dokumen (H-15) dan di penugasan terkait (US-50).
 */
export default function RequestBatchTable({ batches, isUnitView = false, showAssignment = true, topBorder = false }) {
    const units = (batch) => (isUnitView ? batch.status_label : `${batch.completed_unit_count} dari ${batch.unit_count} unit selesai`);

    return (
        <DataTable
            rows={batches}
            topBorder={topBorder}
            columns={[
                {
                    header: 'Permintaan',
                    width: '32%',
                    rowHeader: true,
                    cell: (batch) => (
                        <>
                            <Link href={batch.url} className="text-isi-besar font-semibold break-words text-teks hover:text-aksen-tua hover:underline">
                                {batch.name}
                            </Link>
                            {showAssignment && batch.assignment_code && <div className="mt-0.5 text-ket font-normal break-words text-teks-3">{batch.assignment_code}</div>}
                        </>
                    ),
                },
                { header: 'Tenggat', className: 'whitespace-nowrap', cell: (batch) => <DueDate date={batch.due_date} isPastDue={batch.is_past_due} status={batch.status} /> },
                { header: isUnitView ? 'Status' : 'Unit', className: 'text-teks-2', cell: units },
                { header: 'Kemajuan', width: '34%', cell: (batch) => <RequestProgress progress={batch.progress} /> },
            ]}
            card={(batch) => (
                <CardRow
                    href={batch.url}
                    title={batch.name}
                    meta={
                        <>
                            Tenggat <DueDate date={batch.due_date} isPastDue={batch.is_past_due} status={batch.status} /> · {units(batch)}
                        </>
                    }
                >
                    <RequestProgress progress={batch.progress} />
                </CardRow>
            )}
        />
    );
}
