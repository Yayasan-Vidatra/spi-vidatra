import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '../components/Badge';
import { buttonClass } from '../components/Button';
import Card, { CardHeader } from '../components/Card';
import ClassificationBadge from '../components/ClassificationBadge';
import DataTable, { CardRow } from '../components/DataTable';
import EmptyState from '../components/EmptyState';
import { formatDate, formatDateTime } from '../components/fileFormat';
import PageHeader from '../components/PageHeader';
import StatTile, { StatGrid } from '../components/StatTile';
import AppLayout from '../layouts/AppLayout';

function ListFooter({ total, shown }) {
    return total > shown ? (
        <p className="border-t border-garis-dalam px-6 py-3.5 text-ket text-teks-3 max-md:px-4">
            Menampilkan {shown} dari {total}.
        </p>
    ) : null;
}

/**
 * Kartu daftar di kolom kiri: judul 17px, keterangan, lalu tabel (kartu bertumpuk di HP) atau keadaan kosong.
 */
function ListCard({ title, description, action, isEmpty, emptyText, children }) {
    return (
        <Card>
            <CardHeader title={title} actions={action} />
            {description && <p className="-mt-3 px-6 pb-4 text-ket leading-normal text-teks-3 max-md:px-4">{description}</p>}
            {isEmpty ? <EmptyState inset description={emptyText} /> : children}
        </Card>
    );
}

/**
 * Eskalasi tenggat Piagam yang masih Diteruskan (UC-17), sampai slot Diterima atau tindak lanjut selesai.
 */
function Escalations({ escalations }) {
    const requestOf = (escalation) =>
        [escalation.request ?? escalation.type_label, escalation.assignment_code, escalation.unit].filter(Boolean).join(' · ');

    return (
        <ListCard
            title={`Eskalasi tenggat Piagam (${escalations.total})`}
            description="Slot permintaan yang belum diterima 10 hari kerja setelah tenggat (Piagam Pasal 17 ayat (2)), dan tindak lanjut yang melewati tenggat (Pasal 20 dan 22)."
            isEmpty={escalations.items.length === 0}
            emptyText="Tidak ada eskalasi yang terbuka."
        >
            <DataTable
                topBorder
                rows={escalations.items}
                columns={[
                    {
                        header: 'Dokumen',
                        rowHeader: true,
                        cell: (escalation) => (
                            <Link href={escalation.url} className="tautan break-words">
                                {escalation.name}
                            </Link>
                        ),
                    },
                    { header: 'Permintaan', cell: requestOf },
                    {
                        header: 'Status',
                        cell: (escalation) => (
                            <>
                                {escalation.status_label}, <span className="text-bahaya">{escalation.hold_label}</span>
                            </>
                        ),
                    },
                    { header: 'Tenggat · batas Piagam', className: 'whitespace-nowrap', cell: (escalation) => `${formatDate(escalation.due_date)} · ${formatDate(escalation.charter_deadline)}` },
                    { header: 'Diteruskan', className: 'whitespace-nowrap text-teks-2', cell: (escalation) => formatDateTime(escalation.escalated_at) },
                ]}
                card={(escalation) => (
                    <CardRow href={escalation.url} title={escalation.name} meta={`${requestOf(escalation)} · tenggat ${formatDate(escalation.due_date)} · batas Piagam ${formatDate(escalation.charter_deadline)}`}>
                        <Badge tone="bahaya" size="md">
                            {escalation.status_label}, {escalation.hold_label}
                        </Badge>
                    </CardRow>
                )}
            />
            <ListFooter total={escalations.total} shown={escalations.items.length} />
        </ListCard>
    );
}

/**
 * Daftar slot permintaan: slot terlambat (KF-08) atau slot yang menunggu diperiksa.
 */
function RequestItems({ title, list, emptyText, status, isOverdue = false }) {
    const requestOf = (item) => [item.request, item.assignment_code, item.unit].filter(Boolean).join(' · ');
    const dueOf = (item) => (
        <>
            {formatDate(item.due_date)}
            {item.days_late !== undefined && <span className="text-teks-2"> (lewat {item.days_late} hari)</span>}
        </>
    );

    return (
        <ListCard title={`${title} (${list.total})`} isEmpty={list.items.length === 0} emptyText={emptyText}>
            <DataTable
                topBorder
                rows={list.items}
                columns={[
                    {
                        header: 'Dokumen',
                        rowHeader: true,
                        cell: (item) => (
                            <Link href={item.url} className="tautan break-words">
                                {item.name}
                            </Link>
                        ),
                    },
                    { header: 'Permintaan', cell: requestOf },
                    { header: 'Status', cell: status },
                    { header: 'Tenggat', className: 'whitespace-nowrap', cell: dueOf },
                ]}
                card={(item) => (
                    <CardRow href={item.url} title={item.name} meta={requestOf(item)}>
                        <Badge tone={isOverdue ? 'bahaya' : 'aksen'} size="md">
                            {isOverdue ? `Terlambat · ${item.status_label}` : item.status_label}
                        </Badge>
                        <span className="text-ket text-teks-3">Tenggat {dueOf(item)}</span>
                    </CardRow>
                )}
            />
            <ListFooter total={list.total} shown={list.items.length} />
        </ListCard>
    );
}

function AssignmentsByUnit({ units }) {
    return (
        <ListCard title="Penugasan aktif per unit" isEmpty={units.length === 0} emptyText="Belum ada penugasan aktif.">
            <DataTable
                topBorder
                rows={units}
                rowKey={(unit) => unit.unit}
                columns={[
                    { header: 'Unit', width: '30%', rowHeader: true, cell: (unit) => `${unit.unit} (${unit.assignments.length})` },
                    {
                        header: 'Penugasan',
                        cell: (unit) => (
                            <ul className="flex flex-col gap-1">
                                {unit.assignments.map((assignment) => (
                                    <li key={assignment.id}>
                                        <Link href={assignment.url} className="tautan break-words">
                                            {assignment.code}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        ),
                    },
                ]}
                card={(unit) => (
                    <CardRow title={`${unit.unit} (${unit.assignments.length})`}>
                        {unit.assignments.map((assignment) => (
                            <Link key={assignment.id} href={assignment.url} className="tautan text-isi break-words">
                                {assignment.code}
                            </Link>
                        ))}
                    </CardRow>
                )}
            />
        </ListCard>
    );
}

/**
 * Penugasan aktif: semua untuk Kepala SPI, yang ditunjuk untuk auditor.
 */
function Assignments({ assignments }) {
    const overdueBadge = (assignment) =>
        assignment.overdue_count > 0 ? (
            <Badge tone="peringatan" size="md">
                {assignment.overdue_count} slot terlambat
            </Badge>
        ) : (
            <Badge tone="sukses" size="md">
                Tidak ada slot terlambat
            </Badge>
        );

    return (
        <ListCard title={`Penugasan aktif (${assignments.length})`} isEmpty={assignments.length === 0} emptyText="Belum ada penugasan aktif." action={<Link href="/penugasan" className="tautan text-isi font-medium">Lihat semua</Link>}>
            <DataTable
                topBorder
                rows={assignments}
                columns={[
                    {
                        header: 'Penugasan',
                        width: '40%',
                        rowHeader: true,
                        cell: (assignment) => (
                            <Link href={assignment.url} className="tautan break-words">
                                {assignment.code}
                            </Link>
                        ),
                    },
                    { header: 'Unit', cell: (assignment) => assignment.unit },
                    { header: 'Slot terlambat', cell: overdueBadge },
                    { header: 'Menunggu diperiksa', className: 'text-teks-2', cell: (assignment) => assignment.awaiting_review_count },
                ]}
                card={(assignment) => (
                    <CardRow href={assignment.url} title={assignment.code} meta={`${assignment.unit} · ${assignment.awaiting_review_count} menunggu diperiksa`}>
                        {overdueBadge(assignment)}
                    </CardRow>
                )}
            />
        </ListCard>
    );
}

function FollowUpList({ title, followUps, isOverdue }) {
    return (
        <div className="flex flex-col">
            <h3 className={`border-t border-garis-dalam px-6 pt-4 pb-2 text-isi font-semibold max-md:px-4 ${isOverdue ? 'text-bahaya' : ''}`}>{title}</h3>
            <ul className="divide-y divide-garis-dalam">
                {followUps.map((followUp) => (
                    <li key={followUp.id}>
                        <CardRow
                            href={followUp.url}
                            title={followUp.name}
                            meta={`${followUp.assignment_code} · ${followUp.unit}`}
                            aside={
                                <Badge tone={isOverdue ? 'bahaya' : 'peringatan'} size="md">
                                    Tenggat {formatDate(followUp.due_on)}
                                </Badge>
                            }
                        />
                    </li>
                ))}
            </ul>
        </div>
    );
}

/**
 * Tindak lanjut Piagam (F-21) yang sudah lewat tenggat, lalu yang tenggatnya dalam 5 hari kerja.
 */
function FollowUps({ followUps }) {
    return (
        <ListCard
            title="Tindak lanjut"
            description="Belum selesai dan sudah lewat tenggat, atau tenggatnya dalam 5 hari kerja."
            isEmpty={followUps.overdue.length === 0 && followUps.due_soon.length === 0}
            emptyText="Tidak ada tindak lanjut yang lewat atau mendekati tenggat."
        >
            {followUps.overdue.length > 0 && <FollowUpList title={`Lewat tenggat (${followUps.overdue.length})`} followUps={followUps.overdue} isOverdue />}
            {followUps.due_soon.length > 0 && <FollowUpList title={`Mendekati tenggat (${followUps.due_soon.length})`} followUps={followUps.due_soon} isOverdue={false} />}
        </ListCard>
    );
}

/**
 * Permintaan dokumen terbuka untuk PIC, tenggat terdekat dulu (H-15).
 */
function UnitRequests({ requests }) {
    const countOf = (request) => (request.item_count > 0 ? `${request.item_count} dokumen` : 'tanpa daftar dokumen');
    const pendingOf = (request) => (
        <>
            {request.item_count > 0 || request.pending_count > 0 ? request.pending_count : '-'}
            {request.overdue_count > 0 && <span className="text-bahaya"> · {request.overdue_count} terlambat</span>}
        </>
    );
    const dueOf = (request) => (
        <span className={request.is_past_due ? 'font-medium text-bahaya' : ''}>
            {formatDate(request.due_date)}
            {request.is_past_due && ' (lewat)'}
        </span>
    );

    return (
        <ListCard title="Permintaan dokumen untuk unit Anda" isEmpty={requests.length === 0} emptyText="Tidak ada permintaan yang terbuka.">
            <DataTable
                topBorder
                rows={requests}
                columns={[
                    {
                        header: 'Permintaan',
                        rowHeader: true,
                        cell: (request) => (
                            <>
                                <Link href={request.url} className="tautan break-words">
                                    {request.name}
                                </Link>{' '}
                                <span className="font-normal text-teks-2">({countOf(request)})</span>
                            </>
                        ),
                    },
                    { header: 'Belum diunggah', cell: pendingOf },
                    { header: 'Tenggat', className: 'whitespace-nowrap', cell: dueOf },
                ]}
                card={(request) => (
                    <CardRow href={request.url} title={`${request.name} (${countOf(request)})`}>
                        <span className="text-ket text-teks-3">Belum diunggah {pendingOf(request)}</span>
                        <span className="text-ket text-teks-3">Tenggat {dueOf(request)}</span>
                    </CardRow>
                )}
            />
        </ListCard>
    );
}

/**
 * Yang dibagikan kepada pengguna dan masih berlaku; isinya dibaca di H-10.
 */
function SharesReceived({ shares }) {
    return (
        <ListCard
            title="Dibagikan kepada Anda"
            isEmpty={shares.length === 0}
            emptyText="Belum ada yang dibagikan kepada Anda."
            action={
                shares.length > 0 && (
                    <Link href="/dibagikan" className="tautan text-isi font-medium">
                        Buka Dibagikan kepada Saya
                    </Link>
                )
            }
        >
            <ul className="divide-y divide-garis-dalam border-t border-garis-dalam">
                {shares.map((share) => (
                    <li key={share.id}>
                        <CardRow
                            title={
                                <>
                                    {share.name} <span className="font-normal text-teks-2">({share.type})</span>
                                </>
                            }
                            meta={`Dari ${share.shared_by}${share.assignment_code ? ` · ${share.assignment_code}` : ''} · berlaku sampai ${formatDate(share.expires_on)}`}
                            aside={<ClassificationBadge value={share.classification} label={share.classification_label} />}
                        />
                    </li>
                ))}
            </ul>
        </ListCard>
    );
}

/**
 * Notifikasi terbaru (semua peran), bertaut ke halaman yang boleh dibuka pengguna. Tombol lonceng di bilah atas menuju ke sini.
 */
const VisibleNotificationCount = 5;

function Notifications({ notifications, unreadCount }) {
    const [isShowingAll, setIsShowingAll] = useState(false);
    const shown = isShowingAll ? notifications : notifications.slice(0, VisibleNotificationCount);

    return (
        <div id="notifikasi" className="flex scroll-mt-6 flex-col gap-4">
            <CardHeader
                inset
                title={
                    <>
                        Notifikasi {unreadCount > 0 && <span className="text-isi font-normal text-teks-2">· {unreadCount} belum dibaca</span>}
                    </>
                }
                actions={
                    unreadCount > 0 && (
                        <Link href="/notifikasi/dibaca" method="post" as="button" preserveScroll className={buttonClass({ variant: 'ghost' })}>
                            Tandai semua dibaca
                        </Link>
                    )
                }
            />
            {notifications.length === 0 ? (
                <p className="text-isi text-teks-3">Belum ada notifikasi.</p>
            ) : (
                <ul id="daftar-notifikasi" className="flex flex-col gap-4">
                    {shown.map((notification) => (
                        <li key={notification.id} className="flex gap-3 text-isi leading-normal">
                            <span className={`mt-[7px] size-2 shrink-0 rounded-full ${notification.is_read ? 'bg-garis-kontrol' : 'bg-aksen'}`} />
                            <div className="flex min-w-0 flex-1 flex-col">
                                <span className={`break-words ${notification.is_read ? 'text-teks-2' : 'font-medium'}`}>
                                    {notification.url ? (
                                        <Link href={notification.url} className="tautan">
                                            {notification.message}
                                        </Link>
                                    ) : (
                                        notification.message
                                    )}
                                </span>
                                {notification.other_role && (
                                    <span className="text-ket text-teks-2">
                                        Halamannya dibuka sebagai {notification.other_role}.{' '}
                                        <Link href="/keamanan/pilih-peran" className="tautan">
                                            Ganti peran
                                        </Link>
                                    </span>
                                )}
                                <span className="flex flex-wrap items-center justify-between gap-x-3 text-ket text-teks-3">
                                    {formatDateTime(notification.created_at)}
                                    {!notification.is_read && (
                                        <Link href={`/notifikasi/${notification.id}/dibaca`} method="post" as="button" preserveScroll className="tautan min-h-8 cursor-pointer">
                                            Tandai dibaca
                                        </Link>
                                    )}
                                </span>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {notifications.length > VisibleNotificationCount && (
                <button
                    type="button"
                    aria-expanded={isShowingAll}
                    aria-controls="daftar-notifikasi"
                    onClick={() => setIsShowingAll((current) => !current)}
                    className="tautan min-h-8 cursor-pointer self-start text-isi font-medium"
                >
                    {isShowingAll ? 'Tampilkan 5 terbaru saja' : 'Lihat semua notifikasi'}
                </button>
            )}
        </div>
    );
}

function SideSection({ title, children }) {
    return (
        <div className="flex flex-col gap-3 border-t border-garis-dalam pt-4 text-isi">
            <h3 className="text-isi font-semibold">{title}</h3>
            {children}
        </div>
    );
}

function LatestFiles({ files }) {
    return (
        <SideSection title="Berkas terbaru">
            {files.length === 0 ? (
                <p className="text-teks-3">Belum ada berkas.</p>
            ) : (
                <ul className="flex flex-col gap-3">
                    {files.map((file) => (
                        <li key={file.id} className="flex justify-between gap-3">
                            <span className="flex min-w-0 flex-col gap-0.5">
                                <Link href={file.url} className="tautan [overflow-wrap:anywhere]">
                                    {file.name}
                                </Link>
                                <span className="text-ket text-teks-3">
                                    {file.assignment_code ? `${file.assignment_code} · ` : 'Folder umum · '}
                                    {file.folder} · {formatDateTime(file.updated_at)}
                                </span>
                            </span>
                            <ClassificationBadge value={file.classification} label={file.classification_label} />
                        </li>
                    ))}
                </ul>
            )}
        </SideSection>
    );
}

function StatusRow({ label, isProblem, children }) {
    return (
        <div className="flex justify-between gap-3">
            <span className="shrink-0 text-teks-2">{label}</span>
            <span className={`min-w-0 text-right font-medium break-words ${isProblem ? 'text-peringatan' : 'text-sukses'}`}>{children}</span>
        </div>
    );
}

/**
 * Hasil verifikasi rantai log terakhir, salinan harian (US-24, US-25), cadangan, dan uji pulihkan (Langkah 6b); rinciannya
 * di H-11.
 */
function LogStatus({ logStatus }) {
    const { lastVerification, dailyCopy, backup, url } = logStatus;

    return (
        <SideSection title="Log audit dan cadangan">
            <StatusRow label="Verifikasi rantai" isProblem={lastVerification === null || !lastVerification.is_valid}>
                {lastVerification === null
                    ? 'Belum pernah diverifikasi'
                    : lastVerification.is_valid
                      ? `Utuh, ${lastVerification.checked_rows} baris · ${formatDateTime(lastVerification.occurred_at)}`
                      : `Putus di baris ${lastVerification.broken_at_id} · ${formatDateTime(lastVerification.occurred_at)}`}
            </StatusRow>
            <StatusRow label="Salinan harian" isProblem={dailyCopy.last === null || dailyCopy.last.failed}>
                {dailyCopy.last === null
                    ? 'Belum ada salinan'
                    : dailyCopy.last.failed
                      ? `Bermasalah (${dailyCopy.last.date}): ${dailyCopy.last.problems.join(' ')}`
                      : `Berhasil untuk ${dailyCopy.last.date} · ${formatDateTime(dailyCopy.last.occurred_at)}`}
            </StatusRow>
            <StatusRow label="Cadangan harian" isProblem={backup.last === null || backup.last.failed}>
                {backup.last === null
                    ? backup.configured
                        ? 'Belum ada cadangan'
                        : 'Belum dikonfigurasi'
                    : backup.last.failed
                      ? `Gagal · ${formatDateTime(backup.last.occurred_at)}: ${backup.last.problems.join(' ')}`
                      : `Berhasil · ${formatDateTime(backup.last.occurred_at)}`}
            </StatusRow>
            <StatusRow label="Uji pulihkan" isProblem={backup.restoreTest === null || backup.restoreTest.failed}>
                {backup.restoreTest === null
                    ? 'Belum pernah diuji'
                    : backup.restoreTest.failed
                      ? `Gagal · ${formatDateTime(backup.restoreTest.occurred_at)}: ${backup.restoreTest.problems.join(' ')}`
                      : `Berhasil, ${backup.restoreTest.sampled_files} contoh berkas cocok · ${formatDateTime(backup.restoreTest.occurred_at)}`}
            </StatusRow>
            <Link href={url} className="tautan self-start font-medium">
                Buka Log Audit
            </Link>
        </SideSection>
    );
}

/**
 * Kartu ringkasan di atas dasbor, dihitung dari bagian yang dikirim server untuk peran pengguna.
 */
function summaryTiles({ escalations, pendingApprovals, assignmentsByUnit, logStatus, assignments, followUps, awaitingReview, overdueItems, unitRequests, sharesReceived }) {
    const tiles = [];

    if (escalations) {
        tiles.push({
            label: 'Eskalasi terbuka',
            value: escalations.total,
            note: escalations.total === 0 ? 'Semua dalam batas Piagam' : 'Melewati batas Piagam',
            noteTone: escalations.total === 0 ? 'sukses' : 'bahaya',
        });
    }

    if (pendingApprovals) {
        tiles.push({
            label: 'Menunggu keputusan',
            value: pendingApprovals.requests + pendingApprovals.shares,
            note: `${pendingApprovals.requests} pengajuan · ${pendingApprovals.shares} berbagi Rahasia`,
        });
    }

    if (assignmentsByUnit) {
        tiles.push({
            label: 'Penugasan aktif',
            value: assignmentsByUnit.reduce((total, unit) => total + unit.assignments.length, 0),
            note: assignmentsByUnit.map((unit) => unit.unit).join(', ') || 'Belum ada',
        });
    }

    if (assignments) {
        tiles.push({ label: 'Penugasan aktif', value: assignments.length, note: assignments.map((assignment) => assignment.unit).filter((unit, index, units) => units.indexOf(unit) === index).join(', ') || 'Belum ada' });
    }

    if (awaitingReview) {
        tiles.push({ label: 'Menunggu diperiksa', value: awaitingReview.total, note: 'Unggahan unit' });
    }

    if (overdueItems) {
        tiles.push({ label: 'Slot terlambat', value: overdueItems.total, note: overdueItems.total === 0 ? 'Semua tepat waktu' : 'Lewat tenggat', noteTone: overdueItems.total === 0 ? 'sukses' : 'peringatan' });
    }

    if (followUps) {
        tiles.push({
            label: 'Tindak lanjut lewat tenggat',
            value: followUps.overdue.length,
            note: `${followUps.due_soon.length} mendekati tenggat`,
            noteTone: followUps.overdue.length === 0 ? 'biasa' : 'bahaya',
        });
    }

    if (unitRequests) {
        const pending = unitRequests.reduce((total, request) => total + request.pending_count, 0);
        const overdue = unitRequests.reduce((total, request) => total + request.overdue_count, 0);
        tiles.push({ label: 'Permintaan terbuka', value: unitRequests.length, note: `${pending} dokumen belum diunggah` });
        tiles.push({ label: 'Dokumen terlambat', value: overdue, note: overdue === 0 ? 'Semua dalam tenggat' : 'Lewat tenggat', noteTone: overdue === 0 ? 'sukses' : 'bahaya' });
    }

    if (sharesReceived) {
        tiles.push({ label: 'Dibagikan kepada Anda', value: sharesReceived.length, note: 'Masih berlaku' });
    }

    if (logStatus) {
        const { lastVerification, dailyCopy, backup } = logStatus;
        const hasProblem = dailyCopy.last === null || dailyCopy.last.failed || backup.last === null || backup.last.failed;
        tiles.push({
            label: 'Integritas log',
            value: lastVerification === null ? 'Belum' : lastVerification.is_valid ? 'Utuh' : 'Putus',
            valueTone: lastVerification !== null && !lastVerification.is_valid ? 'bahaya' : undefined,
            note: hasProblem ? 'Salinan harian atau cadangan perlu dicek' : 'Salinan dan cadangan berhasil',
            noteTone: hasProblem ? 'peringatan' : 'sukses',
        });
    }

    return tiles.slice(0, 4);
}

/**
 * H-03 Dasbor per peran (US-28). Server hanya mengirim bagian untuk peran pengguna; bagian yang tidak dikirim tidak
 * ditampilkan.
 */
export default function Dasbor(props) {
    const { notifications, escalations, pendingApprovals, assignmentsByUnit, logStatus, latestFiles, assignments, followUps, awaitingReview, overdueItems, unitRequests, sharesReceived } =
        props;
    const { auth } = usePage().props;
    const today = new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Makassar' });
    const pendingTotal = pendingApprovals ? pendingApprovals.requests + pendingApprovals.shares : 0;
    const tiles = summaryTiles(props);

    return (
        <AppLayout>
            <Head title="Dasbor" />
            <PageHeader
                title="Dasbor"
                description={`${auth.user.role} · ${today}`}
                actions={
                    pendingApprovals && (
                        <Link href={pendingApprovals.url} className={buttonClass()}>
                            Buka Persetujuan{pendingTotal > 0 && ` (${pendingTotal})`}
                        </Link>
                    )
                }
            />

            {tiles.length > 0 && (
                <StatGrid label="Ringkasan">
                    {tiles.map((tile) => (
                        <StatTile key={tile.label} {...tile} />
                    ))}
                </StatGrid>
            )}

            <div className="flex flex-wrap items-start gap-6">
                <div className="flex min-w-0 flex-[3_1_520px] flex-col gap-6">
                    {escalations && <Escalations escalations={escalations} />}
                    {followUps && <FollowUps followUps={followUps} />}
                    {unitRequests && <UnitRequests requests={unitRequests} />}
                    {awaitingReview && (
                        <RequestItems title="Menunggu diperiksa" list={awaitingReview} emptyText="Tidak ada unggahan yang menunggu diperiksa." status={(item) => item.status_label} />
                    )}
                    {overdueItems && (
                        <RequestItems
                            isOverdue
                            title="Slot terlambat"
                            list={overdueItems}
                            emptyText="Tidak ada slot yang lewat tenggat."
                            status={(item) => (
                                <>
                                    <span className="text-bahaya">Terlambat</span> · {item.status_label}
                                </>
                            )}
                        />
                    )}
                    {assignments && <Assignments assignments={assignments} />}
                    {assignmentsByUnit && <AssignmentsByUnit units={assignmentsByUnit} />}
                    {sharesReceived && <SharesReceived shares={sharesReceived} />}
                </div>

                <Card padded className="flex-[2_1_320px]">
                    <Notifications notifications={notifications} unreadCount={auth.user.unread_notification_count} />
                    {latestFiles && <LatestFiles files={latestFiles} />}
                    {logStatus && <LogStatus logStatus={logStatus} />}
                </Card>
            </div>
        </AppLayout>
    );
}
