import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import { Person } from '../../components/Avatar';
import Badge from '../../components/Badge';
import Button, { buttonClass } from '../../components/Button';
import Card, { CardHeader } from '../../components/Card';
import ClassificationBadge from '../../components/ClassificationBadge';
import EmptyState from '../../components/EmptyState';
import EncryptionStatusBadge from '../../components/EncryptionStatusBadge';
import Field, { Select, Textarea } from '../../components/Field';
import { formatBytes, formatDateTime } from '../../components/fileFormat';
import Ikon from '../../components/Ikon';
import Modal from '../../components/Modal';
import PageHeader from '../../components/PageHeader';
import { FileTile } from '../../components/Penanda';
import ScanStatusBadge from '../../components/ScanStatusBadge';
import SharePanel from '../../components/SharePanel';
import AppLayout from '../../layouts/AppLayout';

function Preview({ preview, file, version }) {
    if (preview) {
        return preview.type === 'pdf' ? (
            <iframe src={preview.url} title={`Pratinjau ${file.name}`} className="h-[70vh] w-full rounded-kartu border border-garis" />
        ) : (
            <img src={preview.url} alt={`Pratinjau ${file.name}`} className="max-h-[70vh] w-auto max-w-full rounded-kartu border border-garis" />
        );
    }

    let message = 'Pratinjau hanya tersedia untuk PDF dan gambar. Unduh berkas untuk membukanya.';

    if (version?.scan_status === 'menunggu') {
        message = 'Berkas sedang menunggu pemindaian antivirus. Pratinjau dan unduhan tersedia setelah dinyatakan bersih.';
    } else if (version?.scan_status === 'terinfeksi') {
        message = 'Versi ini terdeteksi mengandung virus dan dikarantina. Berkas ini tidak bisa dibuka atau diunduh.';
    }

    return <EmptyState icon="dokumen" description={message} />;
}

function LabelForm({ file, allowedLabels }) {
    return (
        <Form action={`/berkas/${file.id}`} method="patch" className="flex flex-col gap-3">
            {({ errors, processing }) => (
                <>
                    <Field label={<span className="sr-only">Label</span>} error={errors.classification}>
                        <Select name="classification" defaultValue={file.classification} aria-label="Label">
                            {allowedLabels.map((label) => (
                                <option key={label.value} value={label.value}>
                                    {label.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Button type="submit" size="sm" className="self-start" disabled={processing}>
                        Simpan label
                    </Button>
                </>
            )}
        </Form>
    );
}

function VersionRow({ file, version }) {
    const [isConfirmingRestore, setIsConfirmingRestore] = useState(false);
    const close = () => setIsConfirmingRestore(false);

    return (
        <li className="flex flex-col gap-1.5 py-3 text-isi first:pt-0 last:pb-0">
            <div className="flex flex-wrap items-center gap-2">
                <span className="font-bold">Versi {version.number}</span>
                {version.is_current && <Badge tone="aksen">Terkini</Badge>}
                {version.scan_status !== 'bersih' && <ScanStatusBadge value={version.scan_status} label={version.scan_status_label} />}
                <EncryptionStatusBadge value={version.encryption_status} label={version.encryption_status_label} />
            </div>
            <p className="text-teks-2">
                {version.uploader} · {formatDateTime(version.uploaded_at)} · {formatBytes(version.size)}
                {version.restored_from && ` · dipulihkan dari versi ${version.restored_from}`}
            </p>
            {version.is_encrypted && <p className="text-ket text-teks-2">Disimpan terenkripsi (AES-256)</p>}
            <details className="text-ket text-teks-3">
                <summary className="w-fit cursor-pointer">Sidik berkas (SHA-256)</summary>
                <p className="pt-1 font-mono text-chip break-all">{version.sha256}</p>
            </details>
            <div className="flex flex-wrap items-center gap-x-4">
                {version.download_url && (
                    <a href={version.download_url} className="tautan flex min-h-8 items-center text-ket font-medium">
                        Unduh
                    </a>
                )}
                {version.can.restore && (
                    <button type="button" onClick={() => setIsConfirmingRestore(true)} className="tautan min-h-8 cursor-pointer text-ket font-medium">
                        Pulihkan sebagai versi baru
                    </button>
                )}
            </div>
            {version.can.restore && (
                <Modal open={isConfirmingRestore} onClose={close} title="Pulihkan sebagai versi baru">
                    <Form action={`/berkas/${file.id}/versi/${version.id}/pulihkan`} method="post" className="flex flex-col gap-4" onSuccess={close}>
                        {({ errors, processing }) => (
                            <>
                                <p className="text-isi leading-normal text-teks-2">Isi versi {version.number} akan disalin menjadi versi terbaru. Riwayat versi tetap tersimpan.</p>
                                {errors.version && <Alert>{errors.version}</Alert>}
                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" disabled={processing}>
                                        Ya, pulihkan
                                    </Button>
                                    <Button variant="secondary" onClick={close}>
                                        Batal
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </Modal>
            )}
        </li>
    );
}

function DeleteFile({ file }) {
    const [isConfirming, setIsConfirming] = useState(false);
    const close = () => setIsConfirming(false);

    return (
        <>
            <Button variant="danger-outline" full onClick={() => setIsConfirming(true)}>
                Hapus berkas
            </Button>
            <Modal open={isConfirming} onClose={close} title="Hapus berkas">
                <p className="text-isi leading-normal text-teks-2">Berkas dan semua versinya pindah ke Tempat Sampah. Kepala SPI atau Dewan Pengawas bisa memulihkannya.</p>
                <Form action={`/berkas/${file.id}`} method="delete" className="flex flex-wrap gap-2">
                    {({ processing }) => (
                        <>
                            <Button type="submit" variant="danger-outline" disabled={processing}>
                                Ya, hapus
                            </Button>
                            <Button variant="secondary" onClick={close}>
                                Batal
                            </Button>
                        </>
                    )}
                </Form>
            </Modal>
        </>
    );
}

function RequestDeletion({ file, isPending }) {
    const [isOpen, setIsOpen] = useState(false);
    const close = () => setIsOpen(false);

    if (isPending) {
        return <p className="self-center text-isi text-teks-2">Pengajuan hapus berkas menunggu persetujuan Dewan Pengawas.</p>;
    }

    return (
        <>
            <Button variant="danger-outline" full onClick={() => setIsOpen(true)}>
                Ajukan hapus berkas
            </Button>
            <Modal open={isOpen} onClose={close} title="Ajukan hapus berkas">
                <Form action={`/berkas/${file.id}/pengajuan-hapus`} method="post" className="flex flex-col gap-4" onSuccess={close}>
                    {({ errors, processing }) => (
                        <>
                            <Field label="Berkas ini diunggah orang lain. Alasan hapus (wajib); berkas pindah ke Tempat Sampah setelah disetujui Dewan Pengawas." error={errors.reason}>
                                <Textarea name="reason" rows={3} maxLength={500} />
                            </Field>
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" variant="danger-outline" disabled={processing}>
                                    Kirim pengajuan
                                </Button>
                                <Button variant="secondary" onClick={close}>
                                    Batal
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </Modal>
        </>
    );
}

function AccessHistory({ entries }) {
    return (
        <Card padded>
            <CardHeader inset title="Riwayat akses" />
            {entries.length === 0 ? (
                <p className="text-isi text-teks-3">Belum ada catatan.</p>
            ) : (
                <ul className="flex flex-col divide-y divide-garis-dalam text-isi">
                    {entries.map((entry) => (
                        <li key={entry.id} className="py-3 first:pt-0 last:pb-0">
                            <Person
                                name={entry.user}
                                detail={`${entry.action_label}${entry.version ? ` (versi ${entry.version})` : ''} · ${formatDateTime(entry.occurred_at)}${entry.ip_address ? ` · IP ${entry.ip_address}` : ''}`}
                            />
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

export default function Show({ file, preview, shownVersionId, linkedFrom, versions, allowedLabels, accessHistory, sharing, can, deletionRequestPending }) {
    const currentVersion = versions.find((version) => version.is_current);
    // Tautan bukti membuka versi yang dipilih, yang bisa lebih lama dari versi terkini (US-52).
    const shownVersion = versions.find((version) => version.id === shownVersionId) ?? currentVersion;
    const showsOldVersion = Boolean(shownVersion && currentVersion && shownVersion.id !== currentVersion.id);
    const hasActions = can.delete || can.requestDeletion;

    return (
        <AppLayout rapat>
            <Head title={file.name} />
            <PageHeader
                back={{ href: file.folder_url, label: 'Kembali ke folder' }}
                title={
                    <span className="flex items-center gap-3">
                        <FileTile name={file.name} />
                        <span className="min-w-0 [overflow-wrap:anywhere]">{file.name}</span>
                    </span>
                }
                badge={<ClassificationBadge value={file.classification} label={file.classification_label} />}
                description={
                    <>
                        {file.assignment_code && `${file.assignment_code} · `}
                        {file.folder_path}
                        {file.is_locked && ' · Terkunci, baca saja'}
                        {file.provenance && <span className="block">{file.provenance}</span>}
                    </>
                }
                actions={
                    (hasActions || shownVersion?.download_url) && (
                        <>
                            {shownVersion?.download_url && (
                                // Unduhan, bukan kunjungan Inertia.
                                <a href={shownVersion.download_url} className={buttonClass()}>
                                    <Ikon name="unduh" />
                                    {showsOldVersion ? `Unduh versi ${shownVersion.number}` : 'Unduh versi terkini'}
                                </a>
                            )}
                            {can.delete && <DeleteFile file={file} />}
                            {can.requestDeletion && <RequestDeletion file={file} isPending={deletionRequestPending} />}
                        </>
                    )
                }
            />

            {versions.some((version) => version.encryption_status) && (
                <Alert tone="peringatan" className="text-isi">
                    Label berkas sudah berubah. Isi yang tersimpan sedang {versions.some((version) => version.encryption_status === 'menunggu_enkripsi') ? 'dienkripsi' : 'didekripsi'} ulang di
                    antrean. Akses tetap mengikuti label baru.
                </Alert>
            )}

            {(linkedFrom || showsOldVersion) && (
                <Alert tone="info" role="note" className="text-isi">
                    {linkedFrom ? `Anda membuka versi ${shownVersion.number} yang ditautkan di ${linkedFrom}.` : `Anda membuka versi ${shownVersion.number}.`}
                    {showsOldVersion && (
                        <>
                            {' '}
                            Versi terkini adalah versi {currentVersion.number}.{' '}
                            <Link href={`/berkas/${file.id}`} className="tautan font-medium">
                                Buka versi terkini
                            </Link>
                        </>
                    )}
                </Alert>
            )}

            <div className="flex flex-wrap items-start gap-6">
                <div className="flex min-w-0 flex-[999_1_560px] flex-col gap-6">
                    <section aria-labelledby="pratinjau" className="flex flex-col gap-3">
                        <h2 id="pratinjau" className="text-judul font-bold">
                            {showsOldVersion ? `Pratinjau versi ${shownVersion.number}` : 'Pratinjau'}
                        </h2>
                        <Preview preview={preview} file={file} version={shownVersion} />
                    </section>

                    {accessHistory && <AccessHistory entries={accessHistory} />}
                </div>

                <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-6">
                    {can.changeLabel && allowedLabels.length > 1 && (
                        <Card padded>
                            <CardHeader inset title="Label" />
                            <LabelForm key={file.classification} file={file} allowedLabels={allowedLabels} />
                        </Card>
                    )}

                    <Card padded>
                        <CardHeader inset title="Riwayat versi" />
                        <ul className="flex flex-col divide-y divide-garis-dalam">
                            {versions.map((version) => (
                                <VersionRow key={version.id} file={file} version={version} />
                            ))}
                        </ul>
                    </Card>

                    <SharePanel sharing={sharing} kartu />
                </div>
            </div>
        </AppLayout>
    );
}
