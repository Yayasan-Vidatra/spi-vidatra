import { Head, Link } from '@inertiajs/react';
import { useId } from 'react';
import Alert from '../../components/Alert';
import { initialsOf } from '../../components/BilahAtas';
import { buttonClass } from '../../components/Button';
import Card from '../../components/Card';
import ClassificationBadge from '../../components/ClassificationBadge';
import DataTable from '../../components/DataTable';
import Ikon from '../../components/Ikon';
import PageHeader from '../../components/PageHeader';
import { UnitBadge } from '../../components/Penanda';
import ProgressBar from '../../components/ProgressBar';
import AppLayout from '../../layouts/AppLayout';

const blockEvent = (event) => event.preventDefault();

const tones = {
    sukses: 'text-sukses',
    peringatan: 'text-peringatan',
    bahaya: 'font-medium text-bahaya',
};

function Cell({ cell }) {
    return (
        <span className="flex min-w-0 flex-col gap-0.5 break-words">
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

function ReportTable({ table, sectionTitle, isUnit }) {
    return (
        <div className="flex flex-col border-garis-dalam not-first:border-t">
            {(table.title || table.notes.length > 0) && (
                <div className="flex flex-col gap-1 px-6 py-4 max-md:px-4">
                    {table.title && (
                        <h3 className="flex items-center gap-2.5 text-isi-besar font-bold [overflow-wrap:anywhere]">
                            {isUnit && <UnitBadge unit={table.title} hias />}
                            {table.title}
                        </h3>
                    )}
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
                        width: index === 0 ? '26%' : undefined,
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

const toneClass = { accepted: 'bg-sukses', awaiting_review: 'bg-aksen-muda', needs_fix: 'bg-folder', overdue: 'bg-titik', not_uploaded: 'bg-sisa' };
const progressLabels = { accepted: 'diterima', awaiting_review: 'menunggu diperiksa', needs_fix: 'perlu perbaikan', not_uploaded: 'belum diunggah', overdue: 'terlambat' };

/**
 * Kemajuan satu permintaan sebagai satu kalimat besar dan bilah; semua angkanya tetap tertulis, termasuk yang nol.
 */
function ProgressSummary({ progress, extra }) {
    return (
        <section aria-label="Ringkasan" className="flex flex-wrap items-center gap-x-9 gap-y-5 rounded-kartu bg-permukaan-redup px-7 py-6 max-md:px-5">
            <p className="flex flex-col">
                <span className="text-angka leading-none font-extrabold tracking-judul max-md:text-angka-hp">
                    {progress.accepted} dari {progress.requested}
                </span>
                <span className="mt-1.5 text-isi-besar text-teks-2">dokumen sudah diterima</span>
            </p>
            <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-3">
                <ProgressBar progress={progress} besar />
                <ul className="flex flex-wrap gap-x-5 gap-y-1.5 text-isi">
                    {Object.entries(progressLabels).map(([key, label]) => (
                        <li key={key} className="flex items-center gap-2">
                            <span aria-hidden="true" className={`size-3 rounded-sm ${toneClass[key]}`} />
                            {progress[key]} {label}
                        </li>
                    ))}
                    {extra && (
                        <li>
                            {extra.value} di luar daftar
                        </li>
                    )}
                </ul>
            </div>
        </section>
    );
}

/**
 * Bagian yang kosong atau hanya dua kolom, seperti orang yang terlibat, muat di kolom samping.
 */
const isCompact = (section) => section.tables.every((table) => !table.title && (table.rows.length === 0 || table.columns.length <= 2));

function CompactSection({ section }) {
    return (
        <section aria-label={section.title} className="flex flex-col gap-3">
            <h2 className="text-judul font-bold">{section.title}</h2>
            {section.tables.map((table, index) => (
                <div key={index} className="flex flex-col gap-3 text-isi">
                    {table.notes.map((note) => (
                        <p key={note} className="leading-normal text-teks-2">
                            {note}
                        </p>
                    ))}
                    {table.rows.length === 0 && table.empty && <p className="text-teks-2">{table.empty}</p>}
                    {table.rows.length > 0 && (
                        <ul className="flex flex-col gap-3.5">
                            {table.rows.map((cells, row) => (
                                <li key={row} className="flex items-start gap-3">
                                    <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-full bg-aksen-tint text-ket font-bold text-aksen-tua">
                                        {initialsOf(cells[0].text)}
                                    </span>
                                    <span className="flex min-w-0 flex-col gap-0.5">
                                        <span className="font-semibold">
                                            <Cell cell={cells[0]} />
                                        </span>
                                        {cells[1] && (
                                            <span className="text-ket text-teks-2">
                                                <Cell cell={cells[1]} />
                                            </span>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            ))}
        </section>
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
                            <Ikon name="unduh" />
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

                {report.progress ? (
                    <ProgressSummary progress={report.progress} extra={report.totals.find((total) => total.label === 'Di luar daftar')} />
                ) : (
                    <section aria-label="Ringkasan" className="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-6 rounded-kartu bg-permukaan-redup px-7 py-6 max-md:gap-4 max-md:px-5">
                        {report.totals.map((total) => (
                            <div key={total.label} className="flex min-w-0 flex-col-reverse justify-end gap-1">
                                <span className="text-isi text-teks-2">{total.label}</span>
                                <span className="text-h1 leading-tight font-extrabold">{total.value}</span>
                            </div>
                        ))}
                    </section>
                )}
                {report.totals_note && <p className="-mt-3 text-ket text-teks-2">{report.totals_note}</p>}

                <div className="flex flex-wrap items-start gap-x-8 gap-y-7">
                    <div className="flex min-w-0 flex-[3_1_700px] flex-col gap-7">
                        {report.sections
                            .filter((section) => !isCompact(section))
                            .map((section) => (
                                <section key={section.title} aria-label={section.title} className="flex flex-col gap-3">
                                    <h2 className="text-judul font-bold">{section.title}</h2>
                                    <Card as="div" className="overflow-hidden">
                                        {section.tables.map((table, index) => (
                                            <ReportTable key={index} table={table} sectionTitle={section.title} isUnit={Boolean(report.progress)} />
                                        ))}
                                    </Card>
                                </section>
                            ))}
                    </div>

                    <div className="flex min-w-0 flex-[1_1_240px] flex-col gap-7">
                        <section aria-label="Keterangan" className="flex flex-col gap-3">
                            <h2 className="text-judul font-bold">Keterangan</h2>
                            <dl className="flex flex-col gap-2.5 text-isi">
                                {report.facts.map((fact) => (
                                    <div key={fact.label} className="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3">
                                        <dt className="text-teks-3">{fact.label}</dt>
                                        <dd className="font-medium whitespace-pre-line [overflow-wrap:anywhere]">{fact.value}</dd>
                                    </div>
                                ))}
                            </dl>
                        </section>
                        {report.sections.filter(isCompact).map((section) => (
                            <CompactSection key={section.title} section={section} />
                        ))}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
