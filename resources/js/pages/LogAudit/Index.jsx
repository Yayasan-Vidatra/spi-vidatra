import { Form, Head, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Button, { buttonClass } from '../../components/Button';
import Card from '../../components/Card';
import DataTable from '../../components/DataTable';
import EmptyState from '../../components/EmptyState';
import Field, { Input, Radio, Select, Textarea } from '../../components/Field';
import { formatDateTime } from '../../components/fileFormat';
import FilterForm from '../../components/FilterForm';
import Ikon from '../../components/Ikon';
import Modal from '../../components/Modal';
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
    recipient: 'Penerima',
    shareable: 'Yang dibagikan',
    expires_on: 'Berlaku sampai',
    permission: 'Hak',
    allow_download: 'Boleh unduh',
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
    const activeCount = Object.values(filters).filter((value) => value !== null && value !== undefined && value !== '').length;

    return (
        <FilterForm action="/log-audit" activeCount={activeCount} resetHref="/log-audit">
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
        </FilterForm>
    );
}

const statusTones = {
    sukses: { box: 'bg-sukses-latar', text: 'text-sukses' },
    peringatan: { box: 'bg-peringatan-latar', text: 'text-peringatan' },
    bahaya: { box: 'bg-bahaya-latar', text: 'text-bahaya' },
};

/**
 * Satu keadaan log: kesimpulannya besar, buktinya di bawah, dan cara kerjanya terlipat.
 */
function StatusCard({ title, tone, summary, detail, about, children }) {
    const { box, text } = statusTones[tone];

    return (
        <section aria-label={title} className={`flex min-w-0 flex-col gap-2 rounded-kartu p-5 text-isi leading-normal max-md:p-4 ${box}`}>
            <h2 className={`text-ket font-semibold ${text}`}>{title}</h2>
            <p className={`text-judul leading-snug font-bold break-words ${text}`}>{summary}</p>
            {detail && <p className="break-words text-teks-2">{detail}</p>}
            {children && <div className="flex flex-col items-start gap-3 pt-1.5">{children}</div>}
            <details className="mt-auto pt-1 text-ket text-teks-2">
                <summary className="w-fit cursor-pointer py-1 font-semibold">Cara kerjanya</summary>
                <div className="flex flex-col gap-1.5 pt-1">{about}</div>
            </details>
        </section>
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

    const isBroken = lastVerification !== null && !lastVerification.is_valid;

    return (
        <StatusCard
            title="Verifikasi rantai hash"
            tone={lastVerification === null ? 'peringatan' : isBroken ? 'bahaya' : 'sukses'}
            summary={lastVerification === null ? 'Belum pernah diverifikasi' : isBroken ? `Putus di baris ${lastVerification.broken_at_id}` : `Utuh (${lastVerification.checked_rows} baris)`}
            detail={lastVerification && `Terakhir ${formatDateTime(lastVerification.occurred_at)} oleh ${lastVerification.user}.`}
            about={<p>Setiap baris menyimpan hash baris sebelumnya. Baris yang diubah, dihapus, atau disisipkan membuat rantai putus.</p>}
        >
            {verificationRunning ? (
                <p role="status" className="font-medium">
                    Sedang memverifikasi di antrean, dimulai {formatDateTime(verificationRunning.started_at)} oleh {verificationRunning.user}. Hasilnya tampil di sini setelah selesai.
                </p>
            ) : (
                <Form action="/log-audit/verifikasi" method="post">
                    {({ processing }) => (
                        <Button type="submit" size="sm" variant="secondary" disabled={processing}>
                            Verifikasi sekarang
                        </Button>
                    )}
                </Form>
            )}
        </StatusCard>
    );
}

function DailyCopy({ dailyCopy }) {
    const { last } = dailyCopy;

    return (
        <StatusCard
            title="Salinan harian ke luar server"
            tone={last === null ? 'peringatan' : last.failed ? 'bahaya' : 'sukses'}
            summary={last === null ? 'Belum ada salinan' : last.failed ? `Bermasalah untuk log ${last.date}` : `Berhasil untuk log ${last.date}`}
            detail={last && `${formatDateTime(last.occurred_at)}: ${last.failed ? last.problems.join(' ').replace(/\.$/, '') : `unggah ${last.upload}`}.`}
            about={
                <>
                    <p>
                        Pukul 00.15 WITA log hari sebelumnya disalin ke Shared Drive ({dailyCopy.drive_configured ? 'aktif' : 'belum dikonfigurasi'}) dan hash ujung rantai dikirim ke:{' '}
                        {dailyCopy.recipients.length > 0 ? dailyCopy.recipients.join(', ') : 'belum ada penerima'}.
                    </p>
                    <p>Perubahan penerima diajukan Super Admin dan disetujui Dewan Pengawas di Persetujuan.</p>
                </>
            }
        />
    );
}

function GoogleReview({ googleReview }) {
    const [isOpen, setIsOpen] = useState(false);
    const close = () => setIsOpen(false);
    const { last } = googleReview;

    return (
        <StatusCard
            title="Tinjauan log admin Google"
            tone={googleReview.is_overdue ? 'peringatan' : last?.has_findings ? 'bahaya' : 'sukses'}
            summary={googleReview.is_overdue ? 'Perlu ditinjau' : last.has_findings ? 'Ada temuan' : 'Tidak ada temuan'}
            detail={last ? `Terakhir ${last.reviewed_on} oleh ${last.user}: ${last.has_findings ? 'ada temuan' : 'tidak ada temuan'}. ${last.notes}` : 'Belum ada catatan tinjauan.'}
            about={<p>Tiap 3 bulan Dewan Pengawas meninjau log admin Google Workspace di Google Admin Console lalu mencatat hasilnya di sini.</p>}
        >
            <Button size="sm" variant="secondary" onClick={() => setIsOpen(true)}>
                Catat hasil tinjauan
            </Button>
            <Modal open={isOpen} onClose={close} title="Catat hasil tinjauan">
                <Form action="/log-audit/tinjauan-google" method="post" className="flex flex-col gap-4" onSuccess={close}>
                    {({ errors, processing }) => (
                        <>
                            <Field label="Tanggal tinjauan" error={errors.reviewed_on}>
                                <Input type="date" name="reviewed_on" />
                            </Field>
                            <fieldset className="flex flex-wrap gap-x-5">
                                <legend className="sr-only">Temuan</legend>
                                <Radio name="has_findings" value="0" defaultChecked label="Tidak ada temuan" />
                                <Radio name="has_findings" value="1" label="Ada temuan" />
                            </fieldset>
                            <Field label="Catatan hasil tinjauan (wajib, tersimpan di log audit)" error={errors.notes}>
                                <Textarea name="notes" rows={3} maxLength={2000} />
                            </Field>
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={processing}>
                                    Simpan
                                </Button>
                                <Button variant="secondary" onClick={close}>
                                    Batal
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </Modal>
        </StatusCard>
    );
}

/**
 * Satu baris log di HP.
 */
function LogCard({ log }) {
    return (
        <div className="flex flex-col gap-1.5 px-4 py-3.5 text-isi">
            <span className="font-semibold break-words">{log.action_label}</span>
            <span className="break-words">
                <Subject subject={log.subject} />
            </span>
            <span className="text-ket text-teks-3">
                {log.user}
                {log.active_role && ` sebagai ${log.active_role}`} · {formatDateTime(log.occurred_at)}
                {log.ip_address && ` · IP ${log.ip_address}`}
            </span>
            {Object.keys(log.properties ?? {}).some((key) => key !== 'active_role') && (
                <details className="text-ket [overflow-wrap:anywhere]">
                    <summary className="tautan w-fit cursor-pointer py-1 font-semibold">Rincian</summary>
                    <div className="pt-1">
                        <Properties properties={log.properties} values={log.property_values} />
                    </div>
                </details>
            )}
        </div>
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
                    <a href={exportUrl(filters)} className={buttonClass({ variant: 'secondary' })}>
                        <Ikon name="unduh" />
                        Ekspor CSV
                    </a>
                }
            />

            {hasStatus && (
                <section aria-label="Status log audit" className="grid grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-4 max-md:grid-cols-1 max-md:gap-3">
                    {can.oversee && <Verification lastVerification={lastVerification} verificationRunning={verificationRunning} />}
                    {dailyCopy && <DailyCopy dailyCopy={dailyCopy} />}
                    {googleReview && <GoogleReview googleReview={googleReview} />}
                </section>
            )}

            <Filters key={JSON.stringify(filters)} filters={filters} options={options} />

            <Card className="overflow-hidden">
                {logs.data.length === 0 ? (
                    <EmptyState inset description="Tidak ada log yang cocok." />
                ) : (
                    <DataTable
                        scroll
                        minWidth={880}
                        density="padat"
                        caption="Log audit"
                        rows={logs.data}
                        card={(log) => <LogCard log={log} />}
                        columns={[
                            { header: 'Waktu', width: '13%', className: 'whitespace-nowrap', cell: (log) => formatDateTime(log.occurred_at) },
                            { header: 'Pengguna', width: '13%', cell: (log) => <Actor log={log} /> },
                            { header: 'Aksi', width: '16%', cell: (log) => log.action_label },
                            { header: 'Objek', width: '23%', cell: (log) => <Subject subject={log.subject} /> },
                            { header: 'IP', width: '9%', className: 'whitespace-nowrap', cell: (log) => log.ip_address ?? '-' },
                            {
                                header: 'Rincian',
                                width: '26%',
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
