import { Form, Head, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import { formatDateTime } from '../../components/fileFormat';
import Pagination from '../../components/Pagination';
import AppLayout from '../../layouts/AppLayout';

const inputClass = 'rounded-md border px-2 py-1.5 text-sm';
const primaryButton = 'rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50';

// Label kunci rincian yang umum; kunci lain tampil apa adanya.
const propertyLabels = {
    name: 'Nama',
    original_name: 'Nama berkas',
    code: 'Kode',
    assignment_code: 'Kode penugasan',
    assignment_id: 'ID penugasan',
    folder_id: 'ID folder',
    file_id: 'ID berkas',
    user_id: 'ID pengguna',
    unit: 'Unit',
    unit_id: 'ID unit',
    email: 'Surel',
    roles: 'Peran',
    type: 'Jenis',
    reason: 'Alasan',
    note: 'Catatan',
    notes: 'Catatan',
    status: 'Status',
    result: 'Hasil',
    version: 'Versi',
    version_id: 'ID versi',
    version_count: 'Jumlah versi',
    from: 'Dari',
    to: 'Menjadi',
    due_date: 'Tenggat',
    previous_due_date: 'Tenggat sebelumnya',
    classification: 'Klasifikasi',
    size: 'Ukuran (bita)',
    mime_type: 'Jenis isi',
    sha256: 'SHA-256',
    file_sha256: 'SHA-256 berkas',
    page: 'Halaman',
    count: 'Jumlah',
    rows: 'Jumlah baris',
    items: 'Slot',
    item_count: 'Jumlah slot',
    team_lead: 'Ketua tim',
    can_access_confidential: 'Akses Rahasia',
    ended_sessions: 'Sesi diakhiri',
    approval_request_id: 'ID pengajuan',
    document_request_id: 'ID permintaan',
    window_minutes: 'Rentang (menit)',
    filters: 'Filter',
    payload: 'Isi pengajuan',
    date: 'Tanggal log',
    upload: 'Unggah ke Shared Drive',
    recipients: 'Penerima',
    problems: 'Masalah',
    problem: 'Masalah',
    is_valid: 'Utuh',
    chain_valid: 'Rantai utuh',
    checked_rows: 'Baris diperiksa',
    head_id: 'ID ujung rantai',
    head_hash: 'Hash ujung rantai',
    broken_at_id: 'Putus di baris',
    reviewed_on: 'Tanggal tinjauan',
    has_findings: 'Ada temuan',
    setting: 'Pengaturan',
    subject: 'Objek pengajuan',
    by_substitute: 'Sebagai pengganti',
    holiday: 'Hari libur',
    title: 'Judul',
    delivered_on: 'Tanggal disampaikan',
    due_on: 'Tenggat',
    completed_on: 'Tanggal selesai',
    cause: 'Penyebab',
    escalation_id: 'ID eskalasi',
    escalated_at: 'Dieskalasi pada',
    forwarded_to: 'Diteruskan ke (ID pengguna)',
    scope: 'Cakupan',
    sessions: 'Jumlah sesi',
    ip_addresses: 'Alamat IP',
    statement_id: 'ID teks pernyataan',
    is_new_version: 'Versi baru',
};

const hashPattern = /^[0-9a-f]{40,}$/i;

function PropertyValue({ value }) {
    if (value === null || value === undefined || value === '') {
        return '-';
    }

    if (typeof value === 'boolean') {
        return value ? 'Ya' : 'Tidak';
    }

    if (typeof value === 'string' && hashPattern.test(value)) {
        return (
            <abbr title={value} className="font-mono no-underline">
                {value.slice(0, 12)}…
            </abbr>
        );
    }

    if (Array.isArray(value) && value.every((item) => item === null || typeof item !== 'object')) {
        return value.length > 0 ? value.join(', ') : '-';
    }

    if (typeof value === 'object') {
        return <span className="font-mono text-xs">{JSON.stringify(value)}</span>;
    }

    return String(value);
}

function Properties({ properties, values }) {
    if (!properties || Object.keys(properties).length === 0) {
        return '-';
    }

    return (
        <>
            <dl className="grid grid-cols-[auto_1fr] gap-x-2 gap-y-0.5 text-xs">
                {Object.entries(properties).map(([key, value]) => (
                    <div key={key} className="contents">
                        <dt className="text-gray-500">{propertyLabels[key] ?? key}</dt>
                        <dd className="break-words text-gray-800">
                            <PropertyValue value={values?.[key] ?? value} />
                        </dd>
                    </div>
                ))}
            </dl>
            <details className="mt-1 text-xs">
                <summary className="cursor-pointer text-gray-500">JSON mentah</summary>
                <pre className="mt-1 whitespace-pre-wrap break-all rounded bg-gray-50 p-2 font-mono text-gray-700">{JSON.stringify(properties, null, 2)}</pre>
            </details>
        </>
    );
}

function Subject({ subject }) {
    if (!subject) {
        return '-';
    }

    return (
        <>
            <span className="text-gray-500">{subject.type}:</span> {subject.name ?? <span className="text-gray-500">(tidak ada lagi)</span>}{' '}
            <span className="text-xs text-gray-400">#{subject.id}</span>
        </>
    );
}

function groupActions(actions) {
    return actions.reduce((groups, action) => ({ ...groups, [action.group]: [...(groups[action.group] ?? []), action] }), {});
}

function exportUrl(filters) {
    const query = new URLSearchParams(Object.entries(filters).filter(([, value]) => value !== null && value !== ''));

    return `/log-audit/ekspor${query.toString() ? `?${query}` : ''}`;
}

function Filters({ filters, options }) {
    return (
        <Form action="/log-audit" method="get" className="flex flex-wrap items-end gap-3 rounded-lg border bg-white p-4">
            {({ errors }) => (
                <>
                    <label className="text-sm">
                        Pengguna
                        <select name="user_id" defaultValue={filters.user_id ?? ''} className={`mt-1 block ${inputClass}`}>
                            <option value="">Semua</option>
                            {options.users.map((user) => (
                                <option key={user.id} value={user.id}>
                                    {user.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm">
                        Aksi
                        <select name="action" defaultValue={filters.action ?? ''} className={`mt-1 block max-w-56 ${inputClass}`}>
                            <option value="">Semua</option>
                            {Object.entries(groupActions(options.actions)).map(([group, actions]) => (
                                <optgroup key={group} label={group}>
                                    {actions.map((action) => (
                                        <option key={action.value} value={action.value}>
                                            {action.label}
                                        </option>
                                    ))}
                                </optgroup>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm">
                        Objek
                        <select name="subject_type" defaultValue={filters.subject_type ?? ''} className={`mt-1 block ${inputClass}`}>
                            <option value="">Semua</option>
                            {options.subjectTypes.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-sm">
                        Dari
                        <input type="date" name="from" defaultValue={filters.from ?? ''} className={`mt-1 block ${inputClass}`} />
                    </label>
                    <label className="text-sm">
                        Sampai
                        <input type="date" name="to" defaultValue={filters.to ?? ''} className={`mt-1 block ${inputClass}`} />
                    </label>
                    <button type="submit" className={primaryButton}>
                        Terapkan
                    </button>
                    {Object.values(errors).length > 0 && <p className="w-full text-sm text-red-600">{Object.values(errors)[0]}</p>}
                </>
            )}
        </Form>
    );
}

function Verification({ lastVerification, verificationRunning }) {
    // Selama verifikasi berjalan di antrean, status dan hasilnya dimuat ulang tiap 3 detik.
    const { start, stop } = usePoll(3000, { only: ['lastVerification', 'verificationRunning'] }, { autoStart: false });

    useEffect(() => {
        if (verificationRunning) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [verificationRunning]);

    return (
        <section className="rounded-lg border bg-white p-4">
            <h2 className="font-semibold">Verifikasi rantai hash</h2>
            <p className="mt-1 text-sm text-gray-600">
                Setiap baris menyimpan hash baris sebelumnya. Baris yang diubah, dihapus, atau disisipkan membuat rantai putus.
            </p>
            {lastVerification && (
                <p className={`mt-2 text-sm ${lastVerification.is_valid ? 'text-gray-700' : 'text-red-700'}`}>
                    Terakhir {formatDateTime(lastVerification.occurred_at)} oleh {lastVerification.user}:{' '}
                    {lastVerification.is_valid
                        ? `utuh (${lastVerification.checked_rows} baris)`
                        : `putus di baris ${lastVerification.broken_at_id}`}
                </p>
            )}
            {verificationRunning ? (
                <p role="status" className="mt-3 text-sm text-gray-700">
                    Sedang memverifikasi di antrean, dimulai {formatDateTime(verificationRunning.started_at)} oleh {verificationRunning.user}. Hasilnya tampil di sini
                    setelah selesai.
                </p>
            ) : (
                <Form action="/log-audit/verifikasi" method="post" className="mt-3">
                    {({ processing }) => (
                        <button type="submit" disabled={processing} className={primaryButton}>
                            Verifikasi sekarang
                        </button>
                    )}
                </Form>
            )}
        </section>
    );
}

function DailyCopy({ dailyCopy }) {
    return (
        <section className="rounded-lg border bg-white p-4 text-sm">
            <h2 className="font-semibold">Salinan harian ke luar server</h2>
            <p className="mt-1 text-gray-600">
                Pukul 00.15 WITA log hari sebelumnya disalin ke Shared Drive ({dailyCopy.drive_configured ? 'aktif' : 'belum dikonfigurasi'}) dan hash ujung
                rantai dikirim ke: {dailyCopy.recipients.length > 0 ? dailyCopy.recipients.join(', ') : 'belum ada penerima'}.
            </p>
            <p className="mt-1 text-gray-600">Perubahan penerima diajukan Super Admin dan disetujui Dewan Pengawas di H-09.</p>
            {dailyCopy.last && (
                <p className={`mt-2 ${dailyCopy.last.failed ? 'text-red-700' : 'text-gray-700'}`}>
                    Terakhir {formatDateTime(dailyCopy.last.occurred_at)} untuk log {dailyCopy.last.date}:{' '}
                    {dailyCopy.last.failed ? `bermasalah (${dailyCopy.last.problems.join(' ')})` : `berhasil, unggah ${dailyCopy.last.upload}`}
                </p>
            )}
        </section>
    );
}

function GoogleReview({ googleReview }) {
    return (
        <section className="rounded-lg border bg-white p-4 text-sm">
            <h2 className="font-semibold">Tinjauan log admin Google</h2>
            <p className="mt-1 text-gray-600">
                Tiap 3 bulan Dewan Pengawas meninjau log admin Google Workspace di Google Admin Console lalu mencatat hasilnya di sini.
            </p>
            {googleReview.last ? (
                <p className="mt-2 text-gray-700">
                    Terakhir {googleReview.last.reviewed_on} oleh {googleReview.last.user}: {googleReview.last.has_findings ? 'ada temuan' : 'tidak ada temuan'}.{' '}
                    {googleReview.last.notes}
                </p>
            ) : (
                <p className="mt-2 text-gray-700">Belum ada catatan tinjauan.</p>
            )}
            {googleReview.is_overdue && (
                <p role="status" className="mt-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-amber-900">
                    Tinjauan sudah lewat 3 bulan atau belum pernah dicatat.
                </p>
            )}
            <Form action="/log-audit/tinjauan-google" method="post" className="mt-3 space-y-2" resetOnSuccess>
                {({ errors, processing }) => (
                    <>
                        <label className="block">
                            Tanggal tinjauan
                            <input type="date" name="reviewed_on" className={`mt-1 block ${inputClass}`} />
                        </label>
                        {errors.reviewed_on && <p className="text-red-600">{errors.reviewed_on}</p>}
                        <fieldset className="flex gap-4">
                            <legend className="sr-only">Temuan</legend>
                            <label className="flex items-center gap-2">
                                <input type="radio" name="has_findings" value="0" defaultChecked /> Tidak ada temuan
                            </label>
                            <label className="flex items-center gap-2">
                                <input type="radio" name="has_findings" value="1" /> Ada temuan
                            </label>
                        </fieldset>
                        <label className="block">
                            Catatan hasil tinjauan (wajib, tersimpan di log audit)
                            <textarea name="notes" rows={3} maxLength={2000} className={`mt-1 w-full ${inputClass}`} />
                        </label>
                        {errors.notes && <p className="text-red-600">{errors.notes}</p>}
                        <button type="submit" disabled={processing} className={primaryButton}>
                            Catat hasil tinjauan
                        </button>
                    </>
                )}
            </Form>
        </section>
    );
}

/**
 * H-11 Log Audit (US-24, US-26): penelusuran per peran, ekspor CSV, dan verifikasi rantai hash oleh Dewan Pengawas.
 */
export default function Index({ logs, filters, options, lastVerification, verificationRunning, dailyCopy, googleReview, can }) {
    return (
        <AppLayout>
            <Head title="Log Audit" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-semibold">Log Audit</h1>
                    <p className="mt-1 text-sm text-gray-600">Log hanya bisa ditambah; tidak ada yang bisa mengubah atau menghapusnya dari aplikasi.</p>
                </div>
                <a href={exportUrl(filters)} className="rounded-md border px-3 py-1.5 text-sm font-medium hover:bg-gray-100">
                    Ekspor CSV
                </a>
            </div>

            <div className="mt-6 space-y-6">
                {can.oversee && <Verification lastVerification={lastVerification} verificationRunning={verificationRunning} />}
                {dailyCopy && <DailyCopy dailyCopy={dailyCopy} />}
                {googleReview && <GoogleReview googleReview={googleReview} />}

                <Filters filters={filters} options={options} />

                {logs.data.length === 0 ? (
                    <p className="text-sm text-gray-500">Tidak ada log yang cocok.</p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border bg-white">
                        <table className="w-full min-w-[760px] text-left text-sm">
                            <thead className="border-b text-xs text-gray-500">
                                <tr>
                                    <th className="px-3 py-2 font-medium">Waktu</th>
                                    <th className="px-3 py-2 font-medium">Pengguna</th>
                                    <th className="px-3 py-2 font-medium">Aksi</th>
                                    <th className="px-3 py-2 font-medium">Objek</th>
                                    <th className="px-3 py-2 font-medium">IP</th>
                                    <th className="px-3 py-2 font-medium">Rincian</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {logs.data.map((log) => (
                                    <tr key={log.id} className="align-top">
                                        <td className="whitespace-nowrap px-3 py-2">{formatDateTime(log.occurred_at)}</td>
                                        <td className="px-3 py-2">{log.user}</td>
                                        <td className="px-3 py-2">{log.action_label}</td>
                                        <td className="px-3 py-2">
                                            <Subject subject={log.subject} />
                                        </td>
                                        <td className="px-3 py-2">{log.ip_address ?? '-'}</td>
                                        <td className="max-w-sm px-3 py-2">
                                            <Properties properties={log.properties} values={log.property_values} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination paginator={logs} />
            </div>
        </AppLayout>
    );
}
