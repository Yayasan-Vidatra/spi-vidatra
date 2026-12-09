import { Form, Head } from '@inertiajs/react';
import { formatDateTime } from '../../components/fileFormat';
import AppLayout from '../../layouts/AppLayout';

const inputClass = 'w-full rounded-md border px-2 py-1.5 text-sm';

function DecisionForm({ action, needsSubstituteReason }) {
    return (
        <Form action={action} method="post" className="mt-3 space-y-2 border-t pt-3" resetOnError={['code']}>
            {({ errors, processing }) => (
                <>
                    <label className="block text-sm">
                        Kode 6 digit dari aplikasi autentikator
                        <input name="code" inputMode="numeric" autoComplete="one-time-code" maxLength={6} className={`mt-1 ${inputClass} max-w-40`} />
                    </label>
                    {errors.code && <p className="text-sm text-red-600">{errors.code}</p>}
                    <label className="block text-sm">
                        {needsSubstituteReason
                            ? 'Alasan (wajib): Anda memutuskan sebagai pengganti Ketua Dewan Pengawas, dan Ketua diberi tahu'
                            : 'Alasan (wajib bila menolak)'}
                        <textarea name="reason" rows={2} maxLength={500} className={`mt-1 ${inputClass}`} />
                    </label>
                    {errors.reason && <p className="text-sm text-red-600">{errors.reason}</p>}
                    {errors.decision && <p className="text-sm text-red-600">{errors.decision}</p>}
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="submit"
                            name="decision"
                            value="setujui"
                            disabled={processing}
                            className="rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50"
                        >
                            Setujui
                        </button>
                        <button
                            type="submit"
                            name="decision"
                            value="tolak"
                            disabled={processing}
                            className="rounded-md border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                        >
                            Tolak
                        </button>
                    </div>
                </>
            )}
        </Form>
    );
}

/**
 * H-09 Persetujuan: satu antrean Dewan Pengawas untuk pengajuan perubahan akun dan alur lain (US-22, Langkah 4a) serta
 * berbagi isi Rahasia ke luar tim SPI (US-20), semuanya diputuskan dengan kode 2FA.
 */
export default function Index({ requests, shares }) {
    const isEmpty = requests.length === 0 && shares.length === 0;

    return (
        <AppLayout>
            <Head title="Persetujuan" />
            <h1 className="text-2xl font-semibold">Persetujuan</h1>
            <p className="mt-1 text-sm text-gray-600">
                Pengajuan diputuskan Ketua Dewan Pengawas. Anggota lain memutuskan sebagai pengganti bila Ketua berhalangan (dengan alasan, Ketua diberi
                tahu), atau tanpa alasan pengganti bila pengajuannya dari Ketua atau atas akun Ketua. Pengaju dan pemilik akun yang diajukan tidak bisa
                memutuskan. Pengajuan batal bila tidak diputuskan dalam 7 hari; berbagi batal pada tanggal kedaluwarsanya.
            </p>

            {isEmpty && <p className="mt-6 text-sm text-gray-500">Tidak ada pengajuan yang menunggu.</p>}

            {requests.length > 0 && (
                <section className="mt-6">
                    <h2 className="font-semibold">Pengajuan</h2>
                    <ul className="mt-3 space-y-4">
                        {requests.map((request) => (
                            <li key={request.id} className="rounded-lg border bg-white p-4 text-sm">
                                <p className="font-medium">
                                    {request.summary} <span className="text-xs font-normal text-gray-500">· {request.type_label}</span>
                                </p>
                                {request.details && (
                                    <pre className="mt-2 max-h-80 overflow-y-auto rounded-md bg-gray-50 p-3 font-sans text-sm whitespace-pre-wrap text-gray-800">
                                        {request.details}
                                    </pre>
                                )}
                                <p className="mt-1 text-gray-600">Alasan: {request.reason}</p>
                                <p className="mt-1 text-xs text-gray-500">
                                    Diajukan {request.requested_by} · {formatDateTime(request.requested_at)} · batal {formatDateTime(request.expires_at)}
                                </p>
                                {request.can_decide ? (
                                    <DecisionForm action={`/persetujuan/pengajuan/${request.id}`} needsSubstituteReason={request.needs_substitute_reason} />
                                ) : (
                                    <p className="mt-2 text-xs text-gray-600">
                                        Anda pengaju atau pemilik akun ini, jadi anggota Dewan Pengawas lain yang memutuskan.
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {shares.length > 0 && (
                <section className="mt-8">
                    <h2 className="font-semibold">Berbagi isi Rahasia ke luar tim SPI</h2>
                    <ul className="mt-3 space-y-4">
                        {shares.map((share) => (
                            <li key={share.id} className="rounded-lg border bg-white p-4 text-sm">
                                <p className="font-medium">
                                    {share.object} <span className="text-xs font-normal text-gray-500">· {share.classification_label}</span>
                                </p>
                                <p className="mt-1 text-gray-600">
                                    {share.assignment_code && `${share.assignment_code} · `}
                                    Kepada {share.recipient} · hak {share.permission_label} · sampai {share.expires_on}
                                </p>
                                <p className="mt-1 text-xs text-gray-500">
                                    Diajukan {share.shared_by} · {formatDateTime(share.requested_at)}
                                </p>
                                {share.can_decide ? (
                                    <DecisionForm action={`/persetujuan/berbagi/${share.id}`} needsSubstituteReason={share.needs_substitute_reason} />
                                ) : (
                                    <p className="mt-2 text-xs text-gray-600">Anda mengajukan berbagi ini, jadi anggota Dewan Pengawas lain yang memutuskan.</p>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </AppLayout>
    );
}
