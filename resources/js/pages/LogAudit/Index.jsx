import { Form, Head } from '@inertiajs/react';
import { formatDateTime } from '../../components/fileFormat';
import Pagination from '../../components/Pagination';
import AppLayout from '../../layouts/AppLayout';

const inputClass = 'rounded-md border px-2 py-1.5 text-sm';
const primaryButton = 'rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50';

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
                            {options.actions.map((action) => (
                                <option key={action.value} value={action.value}>
                                    {action.label}
                                </option>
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

function Verification({ lastVerification }) {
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
            <Form action="/log-audit/verifikasi" method="post" className="mt-3">
                {({ processing }) => (
                    <button type="submit" disabled={processing} className={primaryButton}>
                        {processing ? 'Memeriksa...' : 'Verifikasi sekarang'}
                    </button>
                )}
            </Form>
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

/**
 * H-11 Log Audit (US-24, US-26): penelusuran per peran, ekspor CSV, dan verifikasi rantai hash oleh Dewan Pengawas.
 */
export default function Index({ logs, filters, options, lastVerification, dailyCopy, can }) {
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
                {can.oversee && <Verification lastVerification={lastVerification} />}
                {dailyCopy && <DailyCopy dailyCopy={dailyCopy} />}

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
                                        <td className="px-3 py-2">{log.subject ?? '-'}</td>
                                        <td className="px-3 py-2">{log.ip_address ?? '-'}</td>
                                        <td className="max-w-xs break-all px-3 py-2 font-mono text-xs text-gray-600">{log.properties ?? '-'}</td>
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
