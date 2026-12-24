import { Form, Head, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import Alert from '../../components/Alert';
import Button, { buttonClass } from '../../components/Button';
import Card, { CardHeader } from '../../components/Card';
import DataTable from '../../components/DataTable';
import EmptyState from '../../components/EmptyState';
import Field, { Input, Radio, Select, Textarea } from '../../components/Field';
import { formatDateTime } from '../../components/fileFormat';
import PageHeader from '../../components/PageHeader';
import Pagination from '../../components/Pagination';
import AppLayout from '../../layouts/AppLayout';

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
    items: 'Dokumen',
    item_count: 'Jumlah dokumen',
    request: 'Permintaan',
    request_batch_id: 'ID permintaan',
    divisions: 'Bidang',
    requested: 'Diminta',
    evidence_version: 'Versi salinan',
    document_requests: 'Jumlah ruang unit',
    request_items: 'Jumlah dokumen',
    files: 'Jumlah berkas',
    file_versions: 'Jumlah versi',
    confidential_files: 'Jumlah berkas Rahasia',
    shares_no_longer_covering_requests: 'Berbagi yang tidak lagi mencakup permintaan (ID)',
    added_folders: 'Folder ditambahkan',
    renamed_folders: 'Folder berganti nama',
    linked_request_items: 'Dokumen ditautkan (ID)',
    request_items_without_folder: 'Tertunda tanpa folder bukti (ID)',
    previous_version: 'Versi sebelumnya',
    previous_version_id: 'ID versi sebelumnya',
    team_lead: 'Ketua tim',
    can_access_confidential: 'Akses Rahasia',
    ended_sessions: 'Sesi diakhiri',
    approval_request_id: 'ID pengajuan',
    document_request_id: 'ID ruang unit',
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
    holder_count: 'Jumlah pemegang',
    automatic: 'Otomatis',
    previous_code: 'Kode sebelumnya',
    merged_code: 'Kode unit yang digabung',
    merged_name: 'Nama unit yang digabung',
    moved_users: 'Akun dipindah',
    moved_assignments: 'Penugasan dipindah',
    moved_document_requests: 'Permintaan dipindah',
    moved_shares: 'Berbagi dipindah',
    moved_approval_requests: 'Pengajuan dipindah',
    revoked_confidential_shares: 'Berbagi Rahasia dicabut',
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
        return <span className="font-mono text-chip">{JSON.stringify(value)}</span>;
    }

    return String(value);
}

function Properties({ properties, values }) {
    // Peran aktif sudah tampil di kolom Pengguna.
    const entries = Object.entries(properties ?? {}).filter(([key]) => key !== 'active_role');

    if (entries.length === 0) {
        return '-';
    }

    return (
        <>
            <dl className="grid grid-cols-[auto_1fr] gap-x-2 gap-y-0.5 text-ket">
                {entries.map(([key, value]) => (
                    <div key={key} className="contents">
                        <dt className="text-teks-3">{propertyLabels[key] ?? key}</dt>
                        <dd className="break-words text-teks">
                            <PropertyValue value={values?.[key] ?? value} />
                        </dd>
                    </div>
                ))}
            </dl>
            <details className="mt-1 text-ket">
                <summary className="cursor-pointer text-teks-3">JSON mentah</summary>
                <pre className="mt-1 whitespace-pre-wrap break-all rounded-lembar bg-rincian p-2 font-mono text-chip text-teks-2">{JSON.stringify(properties, null, 2)}</pre>
            </details>
        </>
    );
}

/**
 * Pelaku dan peran yang ia pakai saat itu (US-57); log lama dan tindakan sistem tidak memiliki peran.
 */
function Actor({ log }) {
    return (
        <>
            {log.user}
            {log.active_role && <span className="block text-ket text-teks-3">sebagai {log.active_role}</span>}
        </>
    );
}

function Subject({ subject }) {
    if (!subject) {
        return '-';
    }

    return (
        <>
            <span className="text-teks-3">{subject.type}:</span> {subject.name ?? <span className="text-teks-3">(tidak ada lagi)</span>}{' '}
            <span className="text-ket text-teks-redup">#{subject.id}</span>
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
        <Form action="/log-audit" method="get" className="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] items-end gap-3 border-b border-garis-dalam px-6 py-4 max-md:p-4">
            {({ errors }) => (
                <>
                    <Field kecil label="Pengguna">
                        <Select name="user_id" defaultValue={filters.user_id ?? ''}>
                            <option value="">Semua</option>
                            {options.users.map((user) => (
                                <option key={user.id} value={user.id}>
                                    {user.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field kecil label="Aksi">
                        <Select name="action" defaultValue={filters.action ?? ''}>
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
                        </Select>
                    </Field>
                    <Field kecil label="Objek">
                        <Select name="subject_type" defaultValue={filters.subject_type ?? ''}>
                            <option value="">Semua</option>
                            {options.subjectTypes.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field kecil label="Dari">
                        <Input type="date" name="from" defaultValue={filters.from ?? ''} />
                    </Field>
                    <Field kecil label="Sampai">
                        <Input type="date" name="to" defaultValue={filters.to ?? ''} />
                    </Field>
                    <Button type="submit" variant="aksen-outline">
                        Terapkan
                    </Button>
                    {Object.values(errors).length > 0 && <Alert className="col-span-full">{Object.values(errors)[0]}</Alert>}
                </>
            )}
        </Form>
    );
}

function StatusCard({ title, children }) {
    return (
        <Card padded className="text-isi leading-normal">
            <CardHeader inset title={title} />
            {children}
        </Card>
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
        <StatusCard title="Verifikasi rantai hash">
            <p className="text-teks-2">Setiap baris menyimpan hash baris sebelumnya. Baris yang diubah, dihapus, atau disisipkan membuat rantai putus.</p>
            {lastVerification && (
                <p className={lastVerification.is_valid ? 'font-medium text-sukses' : 'font-medium text-bahaya'}>
                    Terakhir {formatDateTime(lastVerification.occurred_at)} oleh {lastVerification.user}:{' '}
                    {lastVerification.is_valid ? `utuh (${lastVerification.checked_rows} baris)` : `putus di baris ${lastVerification.broken_at_id}`}
                </p>
            )}
            {verificationRunning ? (
                <Alert tone="info" className="text-isi">
                    Sedang memverifikasi di antrean, dimulai {formatDateTime(verificationRunning.started_at)} oleh {verificationRunning.user}. Hasilnya tampil di sini setelah selesai.
                </Alert>
            ) : (
                <Form action="/log-audit/verifikasi" method="post">
                    {({ processing }) => (
                        <Button type="submit" size="sm" disabled={processing}>
                            Verifikasi sekarang
                        </Button>
                    )}
                </Form>
            )}
        </StatusCard>
    );
}

function DailyCopy({ dailyCopy }) {
    return (
        <StatusCard title="Salinan harian ke luar server">
            <p className="text-teks-2">
                Pukul 00.15 WITA log hari sebelumnya disalin ke Shared Drive ({dailyCopy.drive_configured ? 'aktif' : 'belum dikonfigurasi'}) dan hash ujung rantai dikirim ke:{' '}
                {dailyCopy.recipients.length > 0 ? dailyCopy.recipients.join(', ') : 'belum ada penerima'}.
            </p>
            <p className="text-teks-2">Perubahan penerima diajukan Super Admin dan disetujui Dewan Pengawas di H-09.</p>
            {dailyCopy.last && (
                <p className={dailyCopy.last.failed ? 'font-medium text-bahaya' : 'font-medium text-sukses'}>
                    Terakhir {formatDateTime(dailyCopy.last.occurred_at)} untuk log {dailyCopy.last.date}:{' '}
                    {dailyCopy.last.failed ? `bermasalah (${dailyCopy.last.problems.join(' ')})` : `berhasil, unggah ${dailyCopy.last.upload}`}
                </p>
            )}
        </StatusCard>
    );
}

function GoogleReview({ googleReview }) {
    return (
        <StatusCard title="Tinjauan log admin Google">
            <p className="text-teks-2">Tiap 3 bulan Dewan Pengawas meninjau log admin Google Workspace di Google Admin Console lalu mencatat hasilnya di sini.</p>
            {googleReview.last ? (
                <p>
                    Terakhir {googleReview.last.reviewed_on} oleh {googleReview.last.user}: {googleReview.last.has_findings ? 'ada temuan' : 'tidak ada temuan'}. {googleReview.last.notes}
                </p>
            ) : (
                <p>Belum ada catatan tinjauan.</p>
            )}
            {googleReview.is_overdue && (
                <Alert tone="peringatan" className="text-isi">
                    Tinjauan sudah lewat 3 bulan atau belum pernah dicatat.
                </Alert>
            )}
            <Form action="/log-audit/tinjauan-google" method="post" className="flex flex-col gap-3 border-t border-garis-dalam pt-4" resetOnSuccess>
                {({ errors, processing }) => (
                    <>
                        <Field kecil label="Tanggal tinjauan" error={errors.reviewed_on}>
                            <Input type="date" name="reviewed_on" />
                        </Field>
                        <fieldset className="flex flex-wrap gap-x-5">
                            <legend className="sr-only">Temuan</legend>
                            <Radio name="has_findings" value="0" defaultChecked label="Tidak ada temuan" />
                            <Radio name="has_findings" value="1" label="Ada temuan" />
                        </fieldset>
                        <Field kecil label="Catatan hasil tinjauan (wajib, tersimpan di log audit)" error={errors.notes}>
                            <Textarea name="notes" rows={3} maxLength={2000} />
                        </Field>
                        <Button type="submit" size="sm" className="self-start" disabled={processing}>
                            Catat hasil tinjauan
                        </Button>
                    </>
                )}
            </Form>
        </StatusCard>
    );
}

/**
 * H-11 Log Audit (US-24, US-26): penelusuran per peran, ekspor CSV, dan verifikasi rantai hash oleh Dewan Pengawas.
 */
export default function Index({ logs, filters, options, lastVerification, verificationRunning, dailyCopy, googleReview, can }) {
    const hasStatus = can.oversee || dailyCopy || googleReview;

    return (
        <AppLayout>
            <Head title="Log Audit" />
            <PageHeader
                title="Log Audit"
                description="Log hanya bisa ditambah; tidak ada yang bisa mengubah atau menghapusnya dari aplikasi."
                actions={
                    <a href={exportUrl(filters)} className={buttonClass({ variant: 'secondary', full: true })}>
                        Ekspor CSV
                    </a>
                }
            />

            {hasStatus && (
                <section aria-label="Status log audit" className="grid grid-cols-[repeat(auto-fit,minmax(300px,1fr))] items-start gap-4 max-md:grid-cols-1">
                    {can.oversee && <Verification lastVerification={lastVerification} verificationRunning={verificationRunning} />}
                    {dailyCopy && <DailyCopy dailyCopy={dailyCopy} />}
                    {googleReview && <GoogleReview googleReview={googleReview} />}
                </section>
            )}

            <Card>
                <Filters filters={filters} options={options} />

                {logs.data.length === 0 ? (
                    <EmptyState inset description="Tidak ada log yang cocok." />
                ) : (
                    <DataTable
                        scroll
                        minWidth={880}
                        density="padat"
                        caption="Log audit"
                        rows={logs.data}
                        columns={[
                            { header: 'Waktu', width: '13%', className: 'whitespace-nowrap', cell: (log) => formatDateTime(log.occurred_at) },
                            { header: 'Pengguna', width: '13%', cell: (log) => <Actor log={log} /> },
                            { header: 'Aksi', width: '16%', cell: (log) => log.action_label },
                            { header: 'Objek', width: '29%', cell: (log) => <Subject subject={log.subject} /> },
                            { header: 'IP', width: '9%', className: 'whitespace-nowrap', cell: (log) => log.ip_address ?? '-' },
                            {
                                header: 'Rincian',
                                width: '20%',
                                className: '[overflow-wrap:anywhere]',
                                cell: (log) => <Properties properties={log.properties} values={log.property_values} />,
                            },
                        ]}
                    />
                )}

                <Pagination paginator={logs} />
            </Card>
        </AppLayout>
    );
}
