import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '../components/Badge';
import { buttonClass } from '../components/Button';
import Card, { CardHeader } from '../components/Card';
import ClassificationBadge from '../components/ClassificationBadge';
import DataTable, { CardRow } from '../components/DataTable';
import DueDate from '../components/DueDate';
import EmptyState from '../components/EmptyState';
import { formatDate, formatDateTime } from '../components/fileFormat';
import Ikon from '../components/Ikon';
import PageHeader from '../components/PageHeader';
import { FileTile, UnitBadge } from '../components/Penanda';
import RequestProgress from '../components/RequestProgress';
import AppLayout from '../layouts/AppLayout';

function ListFooter({ total, shown }) {
    return total > shown ? (
        <p className="border-t border-garis-dalam px-6 py-3.5 text-ket text-teks-3 max-md:px-4">
            Menampilkan {shown} dari {total}.
        </p>
    ) : null;
}

/**
 * Daftar di kolom kiri: judul, keterangan, lalu kartu berisi tabel (kartu bertumpuk di HP) atau keadaan kosong.
 */
function ListCard({ title, description, action, isEmpty = false, emptyText, children }) {
    return (
        <section aria-label={title} className="flex flex-col gap-3">
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h2 className="text-judul font-bold">{title}</h2>
                {action}
                {description && <p className="w-full text-ket leading-normal text-teks-3">{description}</p>}
            </div>
            <Card className="overflow-hidden">{isEmpty ? <EmptyState inset description={emptyText} /> : children}</Card>
        </section>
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
            description="Dokumen permintaan yang belum diterima 10 hari kerja setelah tenggat (Piagam Pasal 17 ayat (2)), dan tindak lanjut yang melewati tenggat (Pasal 20 dan 22)."
        >
            <DataTable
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
 * Daftar dokumen permintaan: yang terlambat (KF-08) atau yang menunggu diperiksa.
 */
function RequestItems({ title, list, status, isOverdue = false }) {
    const requestOf = (item) => [item.request, item.assignment_code, item.unit].filter(Boolean).join(' · ');
    const dueOf = (item) => (
        <>
            {formatDate(item.due_date)}
            {item.days_late !== undefined && <span className="text-teks-2"> (lewat {item.days_late} hari)</span>}
        </>
    );

    return (
        <ListCard title={`${title} (${list.total})`}>
            <DataTable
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
                {assignment.overdue_count} terlambat
            </Badge>
        ) : (
            <span className="text-teks-2">0</span>
        );

    return (
        <ListCard title={`Penugasan aktif (${assignments.length})`} isEmpty={assignments.length === 0} emptyText="Belum ada penugasan aktif." action={<Link href="/penugasan" className="tautan text-isi font-semibold">Lihat semua</Link>}>
            <DataTable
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
                    { header: 'Unit', cell: (assignment) => <UnitBadge unit={assignment.unit} /> },
                    { header: 'Terlambat', cell: overdueBadge },
                    { header: 'Menunggu diperiksa', className: 'text-teks-2', cell: (assignment) => assignment.awaiting_review_count },
                ]}
                card={(assignment) => (
                    <CardRow href={assignment.url} title={assignment.code} meta={`${assignment.unit} · ${assignment.awaiting_review_count} menunggu diperiksa`}>
                        {assignment.overdue_count > 0 && overdueBadge(assignment)}
                    </CardRow>
                )}
            />
        </ListCard>
    );
}

function FollowUpList({ title, followUps, isOverdue }) {
    return (
        <div className="flex flex-col">
            <h3 className={`border-garis-dalam px-6 [div+div>&]:border-t pt-4 pb-2 text-isi font-semibold max-md:px-4 ${isOverdue ? 'text-bahaya' : ''}`}>{title}</h3>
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
        <ListCard title="Permintaan dokumen untuk unit Anda">
            <DataTable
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
            <ul className="divide-y divide-garis-dalam">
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
        <section id="notifikasi" aria-label="Notifikasi" className="flex scroll-mt-24 flex-col gap-4">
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
        </section>
    );
}

function SideSection({ title, children }) {
    return (
        <section aria-label={title} className="flex flex-col gap-3 text-isi">
            <h2 className="text-judul font-bold">{title}</h2>
            {children}
        </section>
    );
}

/** Berkas terbaru yang tampil di Beranda. */
const VisibleFileCount = 5;

function LatestFiles({ files }) {
    return (
        <SideSection title="Berkas terbaru">
            {files.length === 0 ? (
                <p className="text-teks-3">Belum ada berkas.</p>
            ) : (
                <ul className="flex flex-col divide-y divide-garis-dalam">
                    {files.slice(0, VisibleFileCount).map((file) => (
                        <li key={file.id} className="flex items-center gap-3.5 py-2.5 first:pt-0">
                            <FileTile name={file.name} />
                            <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                                <Link href={file.url} className="truncate font-semibold text-teks hover:text-aksen-tua hover:underline" title={file.name}>
                                    {file.name}
                                </Link>
                                <span className="truncate text-ket text-teks-3">
                                    {file.assignment_code ?? 'Regulasi dan Templat'}, {file.folder}
                                </span>
                            </span>
                            {file.classification === 'rahasia' && <ClassificationBadge value={file.classification} label={file.classification_label} />}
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

const taskTones = {
    aksen: { box: 'bg-aksen text-white', soft: 'text-aksen-tint', button: 'bg-permukaan text-aksen-tua' },
    peringatan: { box: 'bg-peringatan-latar text-peringatan', soft: 'text-peringatan', button: 'bg-peringatan text-white' },
    bahaya: { box: 'bg-bahaya-latar text-bahaya', soft: 'text-bahaya', button: 'bg-bahaya text-white' },
};

/** Paling banyak kartu di "menunggu Anda"; sisanya tetap ada di daftar di bawahnya. */
const VisibleTaskCount = 3;

/**
 * Hal yang menunggu pengguna, dari bagian yang dikirim server untuk perannya: satu kartu per jenis dengan yang paling
 * mendesak sebagai judul, atau satu kartu per permintaan untuk PIC. `count` jumlah semua yang sejenis.
 */
function tasksOf({ pendingApprovals, awaitingReview, outdatedLinks, overdueItems, escalations, followUps, unitRequests, logStatus }) {
    const tasks = [];
    const first = (list) => list?.items[0];

    if (pendingApprovals && pendingApprovals.requests + pendingApprovals.shares > 0) {
        const count = pendingApprovals.requests + pendingApprovals.shares;
        tasks.push({
            tone: 'aksen',
            count,
            eyebrow: 'Menunggu keputusan',
            title: `${count} pengajuan perlu diputuskan`,
            note: `${pendingApprovals.requests} pengajuan akun dan penugasan, ${pendingApprovals.shares} berbagi Rahasia`,
            action: 'Buka Persetujuan',
            href: pendingApprovals.url,
        });
    }

    if (first(awaitingReview)) {
        const item = first(awaitingReview);
        tasks.push({ tone: 'aksen', count: awaitingReview.total, eyebrow: 'Menunggu diperiksa', title: `${item.name} dari ${item.unit}`, note: `Untuk ${item.request}`, action: 'Periksa', href: item.url });
    }

    if (first(outdatedLinks)) {
        const link = first(outdatedLinks);
        tasks.push({
            tone: 'peringatan',
            count: outdatedLinks.total,
            eyebrow: 'Versi baru dari unit',
            title: `${link.name} di ${link.folder} masih versi ${link.version_number}`,
            note: `Versi ${link.newer_version_number} dari ${link.unit} sudah diterima`,
            action: 'Lihat berkas',
            href: link.url,
        });
    }

    if (first(overdueItems)) {
        const item = first(overdueItems);
        tasks.push({
            tone: 'bahaya',
            count: overdueItems.total,
            eyebrow: `Lewat tenggat ${item.days_late} hari`,
            title: `${item.unit} belum mengirim ${item.name}`,
            note: `Tenggat ${formatDate(item.due_date)}, ${item.request}`,
            action: 'Buka permintaan',
            href: item.url,
        });
    }

    if (first(escalations)) {
        const item = first(escalations);
        tasks.push({ tone: 'bahaya', count: escalations.total, eyebrow: 'Eskalasi tenggat Piagam', title: `${item.name}, ${item.unit}`, note: `Batas Piagam ${formatDate(item.charter_deadline)}`, action: 'Buka', href: item.url });
    }

    if (followUps?.overdue.length > 0) {
        const [item] = followUps.overdue;
        tasks.push({ tone: 'bahaya', count: followUps.overdue.length, eyebrow: 'Tindak lanjut lewat tenggat', title: `${item.name}, ${item.unit}`, note: `Tenggat ${formatDate(item.due_on)}`, action: 'Buka', href: `${item.url}?tab=tindak-lanjut` });
    }

    if (followUps?.due_soon.length > 0) {
        const [item] = followUps.due_soon;
        tasks.push({
            tone: 'peringatan',
            count: followUps.due_soon.length,
            eyebrow: 'Tindak lanjut mendekati tenggat',
            title: `${item.name}, ${item.unit}`,
            note: `Tenggat ${formatDate(item.due_on)}`,
            action: 'Buka',
            href: `${item.url}?tab=tindak-lanjut`,
        });
    }

    for (const request of unitRequests ?? []) {
        if (request.overdue_count > 0) {
            tasks.push({ tone: 'bahaya', count: 1, eyebrow: 'Lewat tenggat', title: request.name, note: `${request.overdue_count} dokumen terlambat, tenggat ${formatDate(request.due_date)}`, action: 'Kirim dokumen', href: request.url });
        } else if (request.pending_count > 0 || request.item_count === 0) {
            tasks.push({
                tone: 'aksen',
                count: 1,
                eyebrow: `Tenggat ${formatDate(request.due_date)}`,
                title: request.name,
                note: request.item_count > 0 ? `${request.pending_count} dokumen belum diunggah` : 'Tanpa daftar dokumen',
                action: 'Kirim dokumen',
                href: request.url,
            });
        }
    }

    const logProblem = logStatus && logProblemOf(logStatus);

    if (logProblem) {
        tasks.push({ tone: logProblem.isBroken ? 'bahaya' : 'peringatan', count: 1, eyebrow: 'Log audit dan cadangan', title: logProblem.title, note: 'Rinciannya ada di Log Audit', action: 'Buka Log Audit', href: logStatus.url });
    }

    return tasks;
}

function logProblemOf({ lastVerification, dailyCopy, backup }) {
    if (lastVerification && !lastVerification.is_valid) {
        return { isBroken: true, title: `Rantai log putus di baris ${lastVerification.broken_at_id}` };
    }

    const problems = [
        lastVerification === null && 'rantai log belum diverifikasi',
        (dailyCopy.last === null || dailyCopy.last.failed) && 'salinan harian belum berhasil',
        (backup.last === null || backup.last.failed) && 'cadangan harian belum berhasil',
    ].filter(Boolean);

    return problems.length === 0 ? null : { isBroken: false, title: `Perlu dicek: ${problems.join(', ')}` };
}

function TaskCard({ task }) {
    const tone = taskTones[task.tone];

    return (
        <li>
            <Link href={task.href} className={`group flex h-full gap-4 rounded-kartu p-5 md:min-h-52 md:flex-col max-md:items-center max-md:p-4 ${tone.box}`}>
                <span className="flex min-w-0 flex-1 flex-col gap-1.5">
                    <span className={`text-ket font-semibold ${tone.soft}`}>{task.eyebrow}</span>
                    <strong className="text-judul leading-snug font-bold break-words line-clamp-3">{task.title}</strong>
                    <span className={`text-isi leading-normal break-words ${tone.soft}`}>
                        {task.note}
                        {task.count > 1 && `. ${task.count - 1} lainnya di bawah`}
                    </span>
                </span>
                <span className={`flex h-kontrol shrink-0 items-center self-start rounded-full px-5 text-isi font-bold group-hover:underline max-md:self-center max-md:px-4 ${tone.button}`}>{task.action}</span>
            </Link>
        </li>
    );
}

/**
 * Hal yang menunggu pengguna, atau kabar bahwa tidak ada. `clear` menyebut bagian yang sudah dicek dan kosong.
 */
function Tasks({ tasks, clear }) {
    if (tasks.length === 0 && clear.length === 0) {
        return null;
    }

    return (
        <section aria-label="Menunggu Anda" className="flex flex-col gap-3">
            {tasks.length > 0 && (
                <ul className="grid gap-4 max-md:gap-3 md:grid-cols-[repeat(auto-fill,minmax(280px,1fr))]">
                    {tasks.slice(0, VisibleTaskCount).map((task) => (
                        <TaskCard key={`${task.eyebrow}-${task.href}`} task={task} />
                    ))}
                </ul>
            )}
            {clear.length > 0 && (
                <p className="flex items-start gap-2.5 text-isi leading-normal text-sukses">
                    <Ikon name="centang" size={18} className="mt-0.5" />
                    {clear.join(' ')}
                </p>
            )}
        </section>
    );
}

/**
 * Permintaan yang masih terbuka dengan bilah kemajuannya.
 */
function ActiveRequests({ requests }) {
    return (
        <section aria-labelledby="permintaan-berjalan" className="flex flex-col gap-3">
            <div className="flex items-baseline justify-between gap-3">
                <h2 id="permintaan-berjalan" className="text-judul font-bold">
                    Permintaan berjalan
                </h2>
                <Link href="/permintaan-dokumen" className="tautan text-isi font-semibold">
                    Lihat semua
                </Link>
            </div>
            {requests.length === 0 ? (
                <EmptyState icon="masuk" description="Belum ada permintaan dokumen yang aktif." />
            ) : (
                <ul className="flex flex-col gap-3">
                    {requests.map((request) => (
                        <Card as="li" key={request.id}>
                            <Link href={request.url} className="flex flex-col gap-3 rounded-kartu px-5 py-4 text-teks hover:bg-permukaan-redup">
                                <span className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                                    <strong className="min-w-0 text-isi-besar font-bold break-words">{request.name}</strong>
                                    <span className="text-isi text-teks-3">
                                        Tenggat <DueDate date={request.due_date} isPastDue={request.is_past_due} status={request.status} />
                                    </span>
                                </span>
                                <RequestProgress progress={request.progress} />
                            </Link>
                        </Card>
                    ))}
                </ul>
            )}
        </section>
    );
}

function greeting() {
    const hour = Number(new Date().toLocaleTimeString('en-GB', { hour: '2-digit', timeZone: 'Asia/Makassar' }).slice(0, 2));

    return hour < 11 ? 'Selamat pagi' : hour < 15 ? 'Selamat siang' : hour < 18 ? 'Selamat sore' : 'Selamat malam';
}

/**
 * H-03 Beranda per peran (US-28). Yang menunggu pengguna tampil lebih dulu, lalu daftar lengkapnya. Server hanya mengirim
 * bagian untuk peran pengguna; bagian yang tidak dikirim tidak ditampilkan.
 */
export default function Dasbor(props) {
    const { notifications, escalations, assignmentsByUnit, logStatus, latestFiles, assignments, followUps, awaitingReview, overdueItems, unitRequests, sharesReceived, activeRequests, pendingApprovals } = props;
    const { auth } = usePage().props;
    const today = new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Makassar' });
    const tasks = tasksOf(props);
    const taskCount = tasks.reduce((total, task) => total + task.count, 0);
    const clear = [
        pendingApprovals && pendingApprovals.requests + pendingApprovals.shares === 0 && 'Tidak ada pengajuan yang menunggu keputusan.',
        awaitingReview?.total === 0 && 'Tidak ada unggahan yang menunggu diperiksa.',
        overdueItems?.total === 0 && 'Tidak ada dokumen yang lewat tenggat.',
        escalations?.total === 0 && 'Tidak ada eskalasi yang terbuka.',
        followUps && followUps.overdue.length + followUps.due_soon.length === 0 && 'Tidak ada tindak lanjut yang lewat atau mendekati tenggat.',
        unitRequests && tasks.length === 0 && 'Tidak ada dokumen yang perlu dikirim sekarang.',
    ].filter(Boolean);

    return (
        <AppLayout>
            <Head title="Beranda" />
            <PageHeader title={`${greeting()}, ${auth.user.name}`} description={`${today}.${taskCount > 0 ? ` Ada ${taskCount} hal yang menunggu Anda.` : ''}`} />

            <Tasks tasks={tasks} clear={clear} />

            <div className="flex flex-wrap items-start gap-x-8 gap-y-7 pt-2">
                <div className="flex min-w-0 flex-[3_1_520px] flex-col gap-7">
                    {escalations?.total > 0 && <Escalations escalations={escalations} />}
                    {followUps && followUps.overdue.length + followUps.due_soon.length > 0 && <FollowUps followUps={followUps} />}
                    {unitRequests?.length > 0 && <UnitRequests requests={unitRequests} />}
                    {/* Bila hanya satu, kartunya di atas sudah memuat semuanya. */}
                    {awaitingReview?.total > 1 && <RequestItems title="Menunggu diperiksa" list={awaitingReview} status={(item) => item.status_label} />}
                    {overdueItems?.total > 1 && (
                        <RequestItems
                            isOverdue
                            title="Dokumen terlambat"
                            list={overdueItems}
                            status={(item) => (
                                <>
                                    <span className="text-bahaya">Terlambat</span> · {item.status_label}
                                </>
                            )}
                        />
                    )}
                    {activeRequests && <ActiveRequests requests={activeRequests} />}
                    {assignments && <Assignments assignments={assignments} />}
                    {assignmentsByUnit && <AssignmentsByUnit units={assignmentsByUnit} />}
                    {sharesReceived && <SharesReceived shares={sharesReceived} />}
                </div>

                <div className="flex min-w-0 flex-[1_1_300px] flex-col gap-7">
                    {latestFiles && <LatestFiles files={latestFiles} />}
                    <Notifications notifications={notifications} unreadCount={auth.user.unread_notification_count} />
                    {logStatus && <LogStatus logStatus={logStatus} />}
                </div>
            </div>
        </AppLayout>
    );
}
