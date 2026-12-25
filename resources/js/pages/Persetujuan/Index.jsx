import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import { Person } from '../../components/Avatar';
import Badge from '../../components/Badge';
import Button from '../../components/Button';
import EmptyState from '../../components/EmptyState';
import Field, { Input, Textarea } from '../../components/Field';
import { formatDate, formatDateTime } from '../../components/fileFormat';
import PageHeader from '../../components/PageHeader';
import Penjelasan from '../../components/Penjelasan';
import Tabs from '../../components/Tabs';
import AppLayout from '../../layouts/AppLayout';

function DecisionForm({ action, needsSubstituteReason }) {
    return (
        <Form
            action={action}
            method="post"
            resetOnError={['code']}
            className="flex min-w-0 flex-[1_1_300px] flex-col gap-4 rounded-r-kartu border-l border-garis-dalam bg-permukaan-redup p-6 max-md:rounded-r-none max-md:rounded-b-kartu max-md:border-t max-md:border-l-0 max-md:p-4"
        >
            {({ errors, processing }) => (
                <>
                    <h3 className="text-judul font-bold">Keputusan Anda</h3>
                    <Field label="Kode 6 digit dari aplikasi autentikator" error={errors.code}>
                        <Input kode="sedang" name="code" inputMode="numeric" autoComplete="one-time-code" maxLength={6} placeholder="000000" />
                    </Field>
                    <Field
                        label={needsSubstituteReason ? 'Alasan (wajib): Anda memutuskan sebagai pengganti Ketua Dewan Pengawas, dan Ketua diberi tahu' : 'Alasan (wajib bila menolak)'}
                        error={errors.reason}
                    >
                        <Textarea name="reason" rows={3} maxLength={500} />
                    </Field>
                    {errors.decision && <Alert>{errors.decision}</Alert>}
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" name="decision" value="setujui" disabled={processing} className="flex-[1_1_120px]">
                            Setujui
                        </Button>
                        <Button type="submit" name="decision" value="tolak" variant="danger-outline" disabled={processing} className="flex-[1_1_120px]">
                            Tolak
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

function NotDecidable({ children }) {
    return (
        <div className="flex min-w-0 flex-[1_1_300px] items-center rounded-r-kartu border-l border-garis-dalam bg-permukaan-redup p-6 text-isi leading-normal text-teks-2 max-md:rounded-r-none max-md:rounded-b-kartu max-md:border-t max-md:border-l-0 max-md:p-4">
            {children}
        </div>
    );
}

function Detail({ label, wide = false, children }) {
    return (
        <div className={wide ? 'col-span-full' : ''}>
            <dt className="text-ket text-teks-3">{label}</dt>
            <dd className="mt-1 font-medium break-words">{children}</dd>
        </div>
    );
}

/**
 * Satu pengajuan: rincian di kiri, formulir keputusan 2FA di kanan (di bawahnya pada HP).
 */
function ApprovalCard({ badge, expiresAt, title, details, decision }) {
    return (
        <article className="flex flex-wrap rounded-kartu border border-garis bg-permukaan">
            <div className="flex min-w-0 flex-[999_1_460px] flex-col gap-[18px] p-6 max-md:p-4">
                <div className="flex flex-wrap items-center gap-2.5">
                    {badge}
                    {expiresAt && <span className="text-ket text-peringatan">Batal otomatis {formatDateTime(expiresAt)}</span>}
                </div>
                <h2 className="text-h2 leading-snug font-bold break-words">{title}</h2>
                {details}
            </div>
            {decision}
        </article>
    );
}

/**
 * H-09 Persetujuan: satu antrean Dewan Pengawas untuk pengajuan perubahan akun dan alur lain (US-22, Langkah 4a) serta
 * berbagi isi Rahasia ke luar tim SPI (US-20), semuanya diputuskan dengan kode 2FA.
 */
export default function Index({ requests, shares }) {
    const isEmpty = requests.length === 0 && shares.length === 0;
    const [tab, setTab] = useState(requests.length === 0 && shares.length > 0 ? 'berbagi' : 'pengajuan');

    return (
        <AppLayout>
            <Head title="Persetujuan" />
            <PageHeader
                title="Persetujuan"
                description="Pengajuan diputuskan Ketua Dewan Pengawas, dengan kode dari aplikasi autentikator."
            />
            <Penjelasan title="Siapa yang memutuskan, dan sampai kapan?">
                <p>
                    Anggota lain memutuskan sebagai pengganti bila Ketua berhalangan (dengan alasan, Ketua diberi tahu), atau tanpa alasan pengganti bila pengajuannya dari Ketua atau atas akun
                    Ketua. Pengaju dan pemilik akun yang diajukan tidak bisa memutuskan.
                </p>
                <p>Pengajuan batal bila tidak diputuskan dalam 7 hari; berbagi batal pada tanggal kedaluwarsanya.</p>
            </Penjelasan>

            {isEmpty ? (
                <EmptyState inset description="Tidak ada pengajuan yang menunggu." />
            ) : (
                <>
                    <Tabs
                        variant="garis"
                        label="Jenis pengajuan"
                        active={tab}
                        onSelect={setTab}
                        items={[
                            { key: 'pengajuan', label: `Pengajuan (${requests.length})` },
                            { key: 'berbagi', label: `Berbagi isi Rahasia ke luar tim SPI (${shares.length})` },
                        ]}
                    />

                    {tab === 'pengajuan' &&
                        (requests.length === 0 ? (
                            <EmptyState description="Tidak ada pengajuan yang menunggu." />
                        ) : (
                            requests.map((request) => (
                                <ApprovalCard
                                    key={request.id}
                                    badge={
                                        <Badge tone="aksen" size="md">
                                            {request.type_label}
                                        </Badge>
                                    }
                                    expiresAt={request.expires_at}
                                    title={request.summary}
                                    details={
                                        <>
                                            <dl className="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-x-6 gap-y-3.5 text-isi">
                                                <Detail label="Diajukan oleh">
                                                    <Person name={request.requested_by} />
                                                </Detail>
                                                <Detail label="Waktu pengajuan">{formatDateTime(request.requested_at)}</Detail>
                                                <Detail label="Alasan" wide>
                                                    {request.reason}
                                                </Detail>
                                            </dl>
                                            {request.details && (
                                                <pre className="max-h-80 overflow-y-auto rounded-kontrol border border-garis bg-rincian p-4 font-sans text-isi leading-relaxed whitespace-pre-wrap text-netral">
                                                    {request.details}
                                                </pre>
                                            )}
                                        </>
                                    }
                                    decision={
                                        request.can_decide ? (
                                            <DecisionForm action={`/persetujuan/pengajuan/${request.id}`} needsSubstituteReason={request.needs_substitute_reason} />
                                        ) : (
                                            <NotDecidable>Anda pengaju atau pemilik akun ini, jadi anggota Dewan Pengawas lain yang memutuskan.</NotDecidable>
                                        )
                                    }
                                />
                            ))
                        ))}

                    {tab === 'berbagi' &&
                        (shares.length === 0 ? (
                            <EmptyState description="Tidak ada pengajuan yang menunggu." />
                        ) : (
                            shares.map((share) => (
                                <ApprovalCard
                                    key={share.id}
                                    badge={<Badge tone="bahaya">{share.classification_label}</Badge>}
                                    title={share.object}
                                    details={
                                        <dl className="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-x-6 gap-y-3.5 text-isi">
                                            {share.assignment_code && <Detail label="Penugasan">{share.assignment_code}</Detail>}
                                            <Detail label="Kepada">{share.recipient}</Detail>
                                            <Detail label="Hak">{share.permission_label}</Detail>
                                            <Detail label="Sampai">{formatDate(share.expires_on)}</Detail>
                                            <Detail label="Diajukan oleh">
                                                <Person name={share.shared_by} />
                                            </Detail>
                                            <Detail label="Waktu pengajuan">{formatDateTime(share.requested_at)}</Detail>
                                        </dl>
                                    }
                                    decision={
                                        share.can_decide ? (
                                            <DecisionForm action={`/persetujuan/berbagi/${share.id}`} needsSubstituteReason={share.needs_substitute_reason} />
                                        ) : (
                                            <NotDecidable>Anda mengajukan berbagi ini, jadi anggota Dewan Pengawas lain yang memutuskan.</NotDecidable>
                                        )
                                    }
                                />
                            ))
                        ))}
                </>
            )}
        </AppLayout>
    );
}
