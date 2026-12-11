import { Head, Link, usePage } from '@inertiajs/react';
import ClassificationBadge from '../components/ClassificationBadge';
import { formatDateTime } from '../components/fileFormat';
import { requestLabel } from '../components/requestNumber';
import AppLayout from '../layouts/AppLayout';

function ListFooter({ total, shown }) {
    return total > shown ? <p className="mt-2 text-xs text-gray-500">Menampilkan {shown} dari {total}.</p> : null;
}

function Section({ title, description, tone = 'default', children }) {
    return (
        <section className={`rounded-lg border bg-white p-4 ${tone === 'alert' ? 'border-red-200' : ''}`}>
            <h2 className="font-semibold">{title}</h2>
            {description && <p className="mt-1 text-xs text-gray-600">{description}</p>}
            {children}
        </section>
    );
}

function Empty({ children }) {
    return <p className="mt-2 text-sm text-gray-600">{children}</p>;
}

function Table({ headers, children }) {
    return (
        <div className="mt-3 overflow-x-auto">
            <table className="w-full text-left text-sm">
                <thead className="border-b text-gray-600">
                    <tr>
                        {headers.map((header, index) => (
                            <th key={header} className={`py-2 font-medium ${index < headers.length - 1 ? 'pr-3' : ''}`}>
                                {header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y">{children}</tbody>
            </table>
        </div>
    );
}

/**
 * Notifikasi terbaru (semua peran), bertaut ke halaman yang boleh dibuka pengguna.
 */
function Notifications({ notifications, unreadCount }) {
    return (
        <section className="rounded-lg border bg-white p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-semibold">
                    Notifikasi {unreadCount > 0 && <span className="text-sm font-normal text-gray-600">· {unreadCount} belum dibaca</span>}
                </h2>
                {unreadCount > 0 && (
                    <Link href="/notifikasi/dibaca" method="post" as="button" preserveScroll className="text-sm underline">
                        Tandai semua dibaca
                    </Link>
                )}
            </div>
            {notifications.length === 0 ? (
                <Empty>Belum ada notifikasi.</Empty>
            ) : (
                <ul className="mt-3 divide-y">
                    {notifications.map((notification) => (
                        <li key={notification.id} className="flex flex-wrap items-start justify-between gap-2 py-2 text-sm">
                            <div className={notification.is_read ? 'text-gray-600' : 'font-medium'}>
                                {notification.url ? (
                                    <Link href={notification.url} className="underline">
                                        {notification.message}
                                    </Link>
                                ) : (
                                    notification.message
                                )}
                                <p className="mt-0.5 text-xs font-normal text-gray-500">{formatDateTime(notification.created_at)}</p>
                            </div>
                            {!notification.is_read && (
                                <Link
                                    href={`/notifikasi/${notification.id}/dibaca`}
                                    method="post"
                                    as="button"
                                    preserveScroll
                                    className="text-xs text-gray-600 underline"
                                >
                                    Tandai dibaca
                                </Link>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/**
 * Eskalasi tenggat Piagam yang masih Diteruskan (UC-17), sampai slot Diterima atau tindak lanjut selesai.
 */
function Escalations({ escalations }) {
    return (
        <Section
            title={`Eskalasi tenggat Piagam (${escalations.total})`}
            tone="alert"
            description="Slot permintaan yang belum diterima 10 hari kerja setelah tenggat (Piagam Pasal 17 ayat (2)), dan tindak lanjut yang melewati tenggat (Pasal 20 dan 22)."
        >
            {escalations.items.length === 0 ? (
                <Empty>Tidak ada eskalasi yang terbuka.</Empty>
            ) : (
                <>
                    <Table headers={['Dokumen', 'Permintaan', 'Status', 'Tenggat · batas Piagam', 'Diteruskan']}>
                        {escalations.items.map((escalation) => (
                            <tr key={escalation.id}>
                                <td className="py-2 pr-3">
                                    <Link href={escalation.url} className="font-medium underline">
                                        {escalation.name}
                                    </Link>
                                </td>
                                <td className="py-2 pr-3">
                                    {escalation.assignment_code} · {escalation.request_number ? requestLabel(escalation.request_number) : escalation.type_label} ·{' '}
                                    {escalation.unit}
                                </td>
                                <td className="py-2 pr-3">
                                    {escalation.status_label}, <span className="text-red-700">{escalation.hold_label}</span>
                                </td>
                                <td className="py-2 pr-3 whitespace-nowrap">
                                    {escalation.due_date} · {escalation.charter_deadline}
                                </td>
                                <td className="py-2 whitespace-nowrap text-gray-600">{formatDateTime(escalation.escalated_at)}</td>
                            </tr>
                        ))}
                    </Table>
                    <ListFooter total={escalations.total} shown={escalations.items.length} />
                </>
            )}
        </Section>
    );
}

/**
 * Daftar slot permintaan: slot terlambat (KF-08) atau slot yang menunggu diperiksa.
 */
function RequestItems({ title, list, emptyText, status }) {
    return (
        <Section title={`${title} (${list.total})`}>
            {list.items.length === 0 ? (
                <Empty>{emptyText}</Empty>
            ) : (
                <>
                    <Table headers={['Dokumen', 'Permintaan', 'Status', 'Tenggat']}>
                        {list.items.map((item) => (
                            <tr key={item.id}>
                                <td className="py-2 pr-3">
                                    <Link href={item.url} className="font-medium underline">
                                        {item.name}
                                    </Link>
                                </td>
                                <td className="py-2 pr-3">
                                    {item.assignment_code} · {requestLabel(item.request_number)} · {item.unit}
                                </td>
                                <td className="py-2 pr-3">{status(item)}</td>
                                <td className="py-2 whitespace-nowrap">
                                    {item.due_date}
                                    {item.days_late !== undefined && <span className="text-gray-600"> (lewat {item.days_late} hari)</span>}
                                </td>
                            </tr>
                        ))}
                    </Table>
                    <ListFooter total={list.total} shown={list.items.length} />
                </>
            )}
        </Section>
    );
}

/**
 * Pengajuan dan berbagi Rahasia yang menunggu keputusan Dewan Pengawas di H-09.
 */
function PendingApprovals({ pendingApprovals }) {
    const total = pendingApprovals.requests + pendingApprovals.shares;

    return (
        <Section title="Menunggu keputusan di Persetujuan">
            {total === 0 ? (
                <Empty>Tidak ada pengajuan yang menunggu.</Empty>
            ) : (
                <p className="mt-2 text-sm">
                    <span className="font-medium">{pendingApprovals.requests}</span> pengajuan dan{' '}
                    <span className="font-medium">{pendingApprovals.shares}</span> berbagi Rahasia menunggu keputusan.{' '}
                    <Link href={pendingApprovals.url} className="underline">
                        Buka Persetujuan
                    </Link>
                </p>
            )}
        </Section>
    );
}

function AssignmentsByUnit({ units }) {
    return (
        <Section title="Penugasan aktif per unit">
            {units.length === 0 ? (
                <Empty>Belum ada penugasan aktif.</Empty>
            ) : (
                <ul className="mt-3 divide-y text-sm">
                    {units.map((unit) => (
                        <li key={unit.unit} className="py-2">
                            <p className="font-medium">
                                {unit.unit} <span className="font-normal text-gray-600">({unit.assignments.length})</span>
                            </p>
                            <ul className="mt-1 space-y-0.5">
                                {unit.assignments.map((assignment) => (
                                    <li key={assignment.id}>
                                        <Link href={assignment.url} className="underline">
                                            {assignment.code}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

/**
 * Hasil verifikasi rantai log terakhir, salinan harian (US-24, US-25), cadangan, dan uji pulihkan (Langkah 6b); rinciannya
 * di H-11.
 */
function LogStatus({ logStatus }) {
    const { lastVerification, dailyCopy, backup, url } = logStatus;

    return (
        <Section title="Log audit dan cadangan">
            <dl className="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                <dt className="text-gray-600">Verifikasi rantai</dt>
                <dd>
                    {lastVerification === null ? (
                        <span className="text-red-700">Belum pernah diverifikasi</span>
                    ) : lastVerification.is_valid ? (
                        <>
                            Utuh, {lastVerification.checked_rows} baris · {formatDateTime(lastVerification.occurred_at)}
                        </>
                    ) : (
                        <span className="text-red-700">
                            Putus di baris {lastVerification.broken_at_id} · {formatDateTime(lastVerification.occurred_at)}
                        </span>
                    )}
                </dd>
                <dt className="text-gray-600">Salinan harian</dt>
                <dd>
                    {dailyCopy.last === null ? (
                        <span className="text-red-700">Belum ada salinan</span>
                    ) : dailyCopy.last.failed ? (
                        <span className="text-red-700">
                            Bermasalah ({dailyCopy.last.date}): {dailyCopy.last.problems.join(' ')}
                        </span>
                    ) : (
                        <>
                            Berhasil untuk {dailyCopy.last.date} · {formatDateTime(dailyCopy.last.occurred_at)}
                        </>
                    )}
                </dd>
                <dt className="text-gray-600">Cadangan harian</dt>
                <dd>
                    {backup.last === null ? (
                        <span className="text-red-700">{backup.configured ? 'Belum ada cadangan' : 'Belum dikonfigurasi'}</span>
                    ) : backup.last.failed ? (
                        <span className="text-red-700">
                            Gagal · {formatDateTime(backup.last.occurred_at)}: {backup.last.problems.join(' ')}
                        </span>
                    ) : (
                        <>Berhasil · {formatDateTime(backup.last.occurred_at)}</>
                    )}
                </dd>
                <dt className="text-gray-600">Uji pulihkan</dt>
                <dd>
                    {backup.restoreTest === null ? (
                        <span className="text-red-700">Belum pernah diuji</span>
                    ) : backup.restoreTest.failed ? (
                        <span className="text-red-700">
                            Gagal · {formatDateTime(backup.restoreTest.occurred_at)}: {backup.restoreTest.problems.join(' ')}
                        </span>
                    ) : (
                        <>
                            Berhasil, {backup.restoreTest.sampled_files} contoh berkas cocok · {formatDateTime(backup.restoreTest.occurred_at)}
                        </>
                    )}
                </dd>
            </dl>
            <Link href={url} className="mt-2 inline-block text-sm underline">
                Buka Log Audit
            </Link>
        </Section>
    );
}

function LatestFiles({ files }) {
    return (
        <Section title="Berkas terbaru">
            {files.length === 0 ? (
                <Empty>Belum ada berkas.</Empty>
            ) : (
                <ul className="mt-3 divide-y text-sm">
                    {files.map((file) => (
                        <li key={file.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div>
                                <Link href={file.url} className="font-medium underline">
                                    {file.name}
                                </Link>{' '}
                                <ClassificationBadge value={file.classification} label={file.classification_label} />
                                <p className="text-xs text-gray-600">
                                    {file.assignment_code ? `${file.assignment_code} · ` : 'Folder umum · '}
                                    {file.folder}
                                </p>
                            </div>
                            <span className="text-xs whitespace-nowrap text-gray-500">{formatDateTime(file.updated_at)}</span>
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

/**
 * Penugasan aktif: semua untuk Kepala SPI, yang ditunjuk untuk auditor.
 */
function Assignments({ assignments }) {
    return (
        <Section title={`Penugasan aktif (${assignments.length})`}>
            {assignments.length === 0 ? (
                <Empty>Belum ada penugasan aktif.</Empty>
            ) : (
                <Table headers={['Penugasan', 'Unit', 'Slot terlambat', 'Menunggu diperiksa']}>
                    {assignments.map((assignment) => (
                        <tr key={assignment.id}>
                            <td className="py-2 pr-3">
                                <Link href={assignment.url} className="font-medium underline">
                                    {assignment.code}
                                </Link>
                            </td>
                            <td className="py-2 pr-3">{assignment.unit}</td>
                            <td className={`py-2 pr-3 ${assignment.overdue_count > 0 ? 'font-medium text-red-700' : 'text-gray-600'}`}>
                                {assignment.overdue_count}
                            </td>
                            <td className="py-2 text-gray-600">{assignment.awaiting_review_count}</td>
                        </tr>
                    ))}
                </Table>
            )}
        </Section>
    );
}

function FollowUpList({ followUps, isOverdue }) {
    return (
        <ul className="mt-1 divide-y text-sm">
            {followUps.map((followUp) => (
                <li key={followUp.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div>
                        <Link href={followUp.url} className="font-medium underline">
                            {followUp.name}
                        </Link>
                        <p className="text-xs text-gray-600">
                            {followUp.assignment_code} · {followUp.unit}
                        </p>
                    </div>
                    <span className={`whitespace-nowrap ${isOverdue ? 'font-medium text-red-700' : 'text-gray-700'}`}>Tenggat {followUp.due_on}</span>
                </li>
            ))}
        </ul>
    );
}

/**
 * Tindak lanjut Piagam (F-21) yang sudah lewat tenggat, lalu yang tenggatnya dalam 5 hari kerja.
 */
function FollowUps({ followUps }) {
    return (
        <Section title="Tindak lanjut" description="Belum selesai dan sudah lewat tenggat, atau tenggatnya dalam 5 hari kerja.">
            {followUps.overdue.length === 0 && followUps.due_soon.length === 0 ? (
                <Empty>Tidak ada tindak lanjut yang lewat atau mendekati tenggat.</Empty>
            ) : (
                <>
                    {followUps.overdue.length > 0 && (
                        <div className="mt-3 rounded-md border border-red-200 bg-red-50 px-3 py-1">
                            <h3 className="pt-1 text-sm font-medium text-red-800">Lewat tenggat ({followUps.overdue.length})</h3>
                            <FollowUpList followUps={followUps.overdue} isOverdue />
                        </div>
                    )}
                    {followUps.due_soon.length > 0 && (
                        <div className="mt-3">
                            <h3 className="text-sm font-medium">Mendekati tenggat ({followUps.due_soon.length})</h3>
                            <FollowUpList followUps={followUps.due_soon} isOverdue={false} />
                        </div>
                    )}
                </>
            )}
        </Section>
    );
}

/**
 * Permintaan dokumen terbuka untuk unit PIC, tenggat terdekat dulu (H-08).
 */
function UnitRequests({ requests }) {
    return (
        <Section title="Permintaan dokumen untuk unit Anda">
            {requests.length === 0 ? (
                <Empty>Tidak ada permintaan yang terbuka.</Empty>
            ) : (
                <Table headers={['Permintaan', 'Belum diunggah', 'Tenggat']}>
                    {requests.map((request) => (
                        <tr key={request.id}>
                            <td className="py-2 pr-3">
                                <Link href={request.url} className="font-medium underline">
                                    {requestLabel(request.number)}
                                </Link>{' '}
                                <span className="text-gray-600">({request.item_count} dokumen)</span>
                            </td>
                            <td className="py-2 pr-3">
                                {request.pending_count}
                                {request.overdue_count > 0 && <span className="text-red-700"> · {request.overdue_count} terlambat</span>}
                            </td>
                            <td className={`py-2 whitespace-nowrap ${request.is_past_due ? 'font-medium text-red-700' : ''}`}>
                                {request.due_date}
                                {request.is_past_due && ' (lewat)'}
                            </td>
                        </tr>
                    ))}
                </Table>
            )}
        </Section>
    );
}

/**
 * Yang dibagikan kepada pengguna dan masih berlaku; isinya dibaca di H-10.
 */
function SharesReceived({ shares }) {
    return (
        <Section title="Dibagikan kepada Anda">
            {shares.length === 0 ? (
                <Empty>Belum ada yang dibagikan kepada Anda.</Empty>
            ) : (
                <>
                    <ul className="mt-3 divide-y text-sm">
                        {shares.map((share) => (
                            <li key={share.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div>
                                    <span className="font-medium">{share.name}</span> <span className="text-gray-600">({share.type})</span>{' '}
                                    <ClassificationBadge value={share.classification} label={share.classification_label} />
                                    <p className="text-xs text-gray-600">
                                        Dari {share.shared_by}
                                        {share.assignment_code && ` · ${share.assignment_code}`}
                                    </p>
                                </div>
                                <span className="text-xs whitespace-nowrap text-gray-600">Berlaku sampai {share.expires_on}</span>
                            </li>
                        ))}
                    </ul>
                    <Link href="/dibagikan" className="mt-2 inline-block text-sm underline">
                        Buka Dibagikan kepada Saya
                    </Link>
                </>
            )}
        </Section>
    );
}

/**
 * H-03 Dasbor per peran (US-28). Server hanya mengirim bagian untuk peran pengguna; bagian yang tidak dikirim tidak
 * ditampilkan.
 */
export default function Dasbor({
    notifications,
    escalations,
    pendingApprovals,
    assignmentsByUnit,
    logStatus,
    latestFiles,
    assignments,
    followUps,
    awaitingReview,
    overdueItems,
    unitRequests,
    sharesReceived,
}) {
    const { auth } = usePage().props;

    return (
        <AppLayout>
            <Head title="Dasbor" />
            <h1 className="text-2xl font-semibold">Dasbor</h1>
            <p className="mt-2 text-gray-600">
                Selamat datang, {auth.user.name}. Anda masuk sebagai {auth.user.role}.
            </p>

            <div className="mt-6 space-y-6">
                {escalations && <Escalations escalations={escalations} />}
                {pendingApprovals && <PendingApprovals pendingApprovals={pendingApprovals} />}
                {followUps && <FollowUps followUps={followUps} />}
                {unitRequests && <UnitRequests requests={unitRequests} />}
                {awaitingReview && (
                    <RequestItems
                        title="Menunggu diperiksa"
                        list={awaitingReview}
                        emptyText="Tidak ada unggahan yang menunggu diperiksa."
                        status={(item) => item.status_label}
                    />
                )}
                {overdueItems && (
                    <RequestItems
                        title="Slot terlambat"
                        list={overdueItems}
                        emptyText="Tidak ada slot yang lewat tenggat."
                        status={(item) => (
                            <>
                                <span className="text-red-700">Terlambat</span> · {item.status_label}
                            </>
                        )}
                    />
                )}
                {assignments && <Assignments assignments={assignments} />}
                {assignmentsByUnit && <AssignmentsByUnit units={assignmentsByUnit} />}
                {sharesReceived && <SharesReceived shares={sharesReceived} />}
                <Notifications notifications={notifications} unreadCount={auth.user.unread_notification_count} />
                {latestFiles && <LatestFiles files={latestFiles} />}
                {logStatus && <LogStatus logStatus={logStatus} />}
            </div>
        </AppLayout>
    );
}
