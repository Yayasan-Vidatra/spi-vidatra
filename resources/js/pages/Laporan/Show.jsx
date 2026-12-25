import { Head, Link } from '@inertiajs/react';
import { useId } from 'react';
import Alert from '../../components/Alert';
import { buttonClass } from '../../components/Button';
import Card, { CardHeader } from '../../components/Card';
import ClassificationBadge from '../../components/ClassificationBadge';
import DataTable from '../../components/DataTable';
import Ikon from '../../components/Ikon';
import PageHeader from '../../components/PageHeader';
import AppLayout from '../../layouts/AppLayout';

const blockEvent = (event) => event.preventDefault();

const tones = {
    sukses: 'text-sukses',
    peringatan: 'text-peringatan',
    bahaya: 'font-medium text-bahaya',
};

function Cell({ cell }) {
    return (
        <span className="flex min-w-0 flex-col gap-0.5 [overflow-wrap:anywhere]">
            {cell.url ? (
                <Link href={cell.url} className="tautan">
                    {cell.text}
                </Link>
            ) : (
                <span className={tones[cell.tone] ?? ''}>{cell.text}</span>
            )}
            {cell.notes.map((note) => (
                <span key={note} className="text-ket text-teks-3">
                    {note}
                </span>
            ))}
        </span>
    );
}

/**
 * Di HP setiap baris menjadi satu kartu: kolom pertama sebagai judul, kolom lain sebagai pasangan label dan nilai.
 */
function RowCard({ columns, cells }) {
    return (
        <div className="flex flex-col gap-2 px-4 py-3.5 text-isi">
            <div className="font-medium">
                <Cell cell={cells[0]} />
            </div>
            <dl className="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-x-3 gap-y-1.5">
                {cells.slice(1).map((cell, index) => (
                    <div key={columns[index + 1]} className="contents">
                        <dt className="text-teks-3">{columns[index + 1]}</dt>
                        <dd>
                            <Cell cell={cell} />
                        </dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}

function ReportTable({ table, sectionTitle }) {
    return (
        <div className="flex flex-col border-t border-garis-dalam">
            {(table.title || table.notes.length > 0) && (
                <div className="flex flex-col gap-1 px-6 py-4 max-md:px-4">
                    {table.title && <h3 className="font-semibold [overflow-wrap:anywhere]">{table.title}</h3>}
                    {table.notes.map((note) => (
                        <p key={note} className="text-isi leading-normal text-teks-2">
                            {note}
                        </p>
                    ))}
                </div>
            )}
            {table.rows.length > 0 && (
                <DataTable
                    caption={table.title ?? sectionTitle}
                    density="padat"
                    topBorder={Boolean(table.title || table.notes.length > 0)}
                    rows={table.rows.map((cells, index) => ({ id: index, cells }))}
                    columns={table.columns.map((column, index) => ({
                        header: column,
                        width: index === 0 ? '34%' : undefined,
                        rowHeader: index === 0,
                        cell: (row) => <Cell cell={row.cells[index]} />,
                    }))}
                    card={(row) => <RowCard columns={table.columns} cells={row.cells} />}
                />
            )}
            {table.rows.length === 0 && table.empty && <p className={`px-6 pb-4 text-isi text-teks-3 max-md:px-4 ${table.title || table.notes.length > 0 ? '' : 'pt-4'}`}>{table.empty}</p>}
        </div>
    );
}

/**
 * Identitas pembaca berulang di atas isi laporan. Tidak menghalangi klik dan disembunyikan dari pembaca layar.
 */
function Watermark({ text }) {
    const patternId = useId();

    return (
        <svg aria-hidden="true" data-tampilan="watermark" className="pointer-events-none absolute inset-0 z-10 size-full text-netral opacity-[0.13]">
            <defs>
                <pattern id={patternId} width="520" height="170" patternUnits="userSpaceOnUse" patternTransform="rotate(-24)">
                    <text x="0" y="60" fill="currentColor" fontSize="15" fontWeight="600">
                        {text}
                    </text>
                    <text x="-260" y="145" fill="currentColor" fontSize="15" fontWeight="600">
                        {text}
                    </text>
                    <text x="260" y="145" fill="currentColor" fontSize="15" fontWeight="600">
                        {text}
                    </text>
                </pattern>
            </defs>
            <rect width="100%" height="100%" fill={`url(#${patternId})`} />
        </svg>
    );
}

/**
 * H-19 Laporan Gabungan (US-58 sampai US-60). Isinya disusun server dan sama dengan PDF-nya. Pengurus Yayasan membaca dengan
 * watermark, tanpa ekspor, dan isinya tidak ikut tercetak.
 */
export default function Show({ report, back, exportUrl, watermark }) {
    const readOnlyProps = watermark ? { onContextMenu: blockEvent, onDragStart: blockEvent, onCopy: blockEvent } : {};

    return (
        <AppLayout rapat>
            <Head title={`${report.kind}: ${report.title}`} />
            <PageHeader
                back={back}
                title={report.title}
                description={report.kind}
                badge={report.has_confidential && <ClassificationBadge value="rahasia" label="Rahasia" />}
                actions={
                    exportUrl && (
                        // Unduhan, bukan kunjungan Inertia.
                        <a href={exportUrl} className={buttonClass()}>
                            Ekspor PDF
                        </a>
                    )
                }
            />

            {watermark && (
                <>
                    <Alert tone="netral" role="note" className="text-isi print:hidden">
                        <span className="flex items-start gap-2">
                            <Ikon name="mata" size={16} />
                            Mode baca saja. Laporan ini diberi watermark nama, surel, dan waktu Anda membaca, dan setiap pembacaan tercatat.
                        </span>
                    </Alert>
                    <p className="hidden text-isi print:block">Laporan ini hanya bisa dibaca di aplikasi; mencetak tidak diizinkan.</p>
                </>
            )}

            <div className={`relative flex flex-col gap-6 ${watermark ? 'overflow-hidden select-none print:hidden' : ''}`} {...readOnlyProps}>
                {watermark && <Watermark text={watermark} />}

                <Card padded>
                    <dl className="grid gap-x-8 gap-y-3 text-isi md:grid-cols-2">
                        {report.facts.map((fact) => (
                            <div key={fact.label} className="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3">
                                <dt className="text-teks-3">{fact.label}</dt>
                                <dd className="whitespace-pre-line [overflow-wrap:anywhere]">{fact.value}</dd>
                            </div>
                        ))}
                    </dl>
                </Card>

                <div className="flex flex-col gap-2">
                    <section aria-label="Ringkasan" className="grid grid-cols-[repeat(auto-fit,minmax(130px,1fr))] gap-4 max-md:gap-3">
                        {report.totals.map((total) => (
                            <div key={total.label} className="flex min-w-0 flex-col gap-1 rounded-kartu border border-garis bg-permukaan p-4">
                                <span className="text-ket text-teks-2">{total.label}</span>
                                <span className="text-status font-semibold">{total.value}</span>
                            </div>
                        ))}
                    </section>
                    {report.totals_note && <p className="text-ket text-teks-2">{report.totals_note}</p>}
                </div>

                {report.sections.map((section) => (
                    <Card key={section.title} aria-label={section.title}>
                        <CardHeader title={section.title} />
                        {section.tables.map((table, index) => (
                            <ReportTable key={index} table={table} sectionTitle={section.title} />
                        ))}
                    </Card>
                ))}
            </div>
        </AppLayout>
    );
}
