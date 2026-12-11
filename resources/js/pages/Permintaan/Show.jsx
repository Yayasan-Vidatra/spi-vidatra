import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import { FormPanel } from '../../components/Card';
import DueDateWarning from '../../components/DueDateWarning';
import Field, { Input, Radio, Textarea } from '../../components/Field';
import { formatDateTime } from '../../components/fileFormat';
import PageHeader from '../../components/PageHeader';
import RequestItemCard from '../../components/RequestItemCard';
import ScanStatusBadge from '../../components/ScanStatusBadge';
import { requestLabel } from '../../components/requestNumber';
import AppLayout from '../../layouts/AppLayout';

/**
 * Hasil periksa satu slot (US-17): Diterima atau Perlu Perbaikan dengan catatan wajib. Nonaktif selama
 * berkas masih menunggu pindai; server menolaknya juga.
 */
function ReviewForm({ assignmentId, documentRequestId, item, maxNoteLength }) {
    const isDisabled = item.review_waits_for_scan;

    return (
        <Form action={`/penugasan/${assignmentId}/permintaan/${documentRequestId}/slot/${item.id}/periksa`} method="post" resetOnSuccess>
            {({ errors, processing }) => (
                <FormPanel>
                    <fieldset disabled={isDisabled || processing} className="flex min-w-0 flex-col gap-3 disabled:opacity-60">
                        <legend className="sr-only">Hasil periksa</legend>
                        <p aria-hidden="true" className="text-isi font-semibold">
                            Hasil periksa
                        </p>
                        <input type="hidden" name="version_id" value={item.version_id ?? ''} />
                        <div className="flex flex-wrap gap-x-5">
                            <Radio name="result" value="diterima" label="Diterima" />
                            <Radio name="result" value="perlu_perbaikan" label="Perlu Perbaikan" />
                        </div>
                        {errors.result && <Alert>{errors.result}</Alert>}
                        <Field label={<span className="sr-only">Catatan untuk {item.name}</span>} error={errors.note}>
                            <Textarea name="note" rows={2} maxLength={maxNoteLength} placeholder="Catatan (wajib)" />
                        </Field>
                        {errors.version_id && <Alert>{errors.version_id}</Alert>}
                        <div className="flex flex-wrap items-center gap-3">
                            <Button type="submit" size="sm">
                                Simpan hasil periksa
                            </Button>
                            <span className="text-ket leading-normal text-teks-3">
                                {isDisabled
                                    ? 'Menunggu pindai: berkas belum bisa diperiksa sampai dinyatakan bersih.'
                                    : 'Diterima bersifat final: slot terkunci untuk unit dan disalin ke 04 Bukti Unit.'}
                            </span>
                        </div>
                    </fieldset>
                </FormPanel>
            )}
        </Form>
    );
}

/**
 * Ubah tenggat (US-18): tanggal baru dan alasan wajib, yang dicatat di log dan dikirim ke PIC. Pengingat untuk
 * tenggat baru dikirim ulang; eskalasi yang sudah terkirim tetap.
 */
function DueDateForm({ assignmentId, documentRequest, today, holidays, maxReasonLength, onDone }) {
    const [dueDate, setDueDate] = useState(documentRequest.due_date);

    return (
        <Form action={`/penugasan/${assignmentId}/permintaan/${documentRequest.id}/tenggat`} method="patch" onSuccess={onDone} className="max-w-[560px]">
            {({ errors, processing }) => (
                <FormPanel>
                    <fieldset disabled={processing} className="flex min-w-0 flex-col gap-3">
                        <legend className="sr-only">Ubah tenggat</legend>
                        <p aria-hidden="true" className="text-isi font-semibold">
                            Ubah tenggat
                        </p>
                        <Field label="Tenggat baru" error={errors.due_date}>
                            <Input name="due_date" type="date" min={today} defaultValue={documentRequest.due_date} onChange={(event) => setDueDate(event.target.value)} />
                        </Field>
                        <DueDateWarning date={dueDate} holidays={holidays} />
                        <Field label="Alasan (wajib, dikirim ke PIC unit)" error={errors.reason}>
                            <Textarea name="reason" rows={2} maxLength={maxReasonLength} />
                        </Field>
                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" size="sm">
                                Simpan tenggat
                            </Button>
                            <Button size="sm" variant="secondary" onClick={onDone}>
                                Batal
                            </Button>
                        </div>
                    </fieldset>
                </FormPanel>
            )}
        </Form>
    );
}

/**
 * H-07 detail permintaan: status tiap slot (KF-08), pemeriksaan auditor (US-17), dan ubah tenggat (US-18).
 */
export default function Show({ assignment, documentRequest, items, maxNoteLength, maxReasonLength, today, holidays }) {
    const [isEditingDueDate, setIsEditingDueDate] = useState(false);

    return (
        <AppLayout rapat>
            <Head title={`${requestLabel(documentRequest.number)} · ${assignment.code}`} />
            <PageHeader
                breadcrumb={[
                    { label: 'Penugasan', href: '/penugasan' },
                    { label: assignment.code, href: `/penugasan/${assignment.id}` },
                    { label: 'Permintaan dokumen', href: `/penugasan/${assignment.id}/permintaan` },
                    { label: requestLabel(documentRequest.number) },
                ]}
                title={`${requestLabel(documentRequest.number)} · ${documentRequest.unit}`}
                description={
                    <>
                        {assignment.code} · Tenggat {documentRequest.due_date}
                        {documentRequest.is_past_due && (
                            <>
                                {' '}
                                <span className="font-medium text-bahaya">(sudah lewat)</span>
                            </>
                        )}{' '}
                        · Dibuat oleh {documentRequest.creator} · {documentRequest.status_label}
                        {documentRequest.due_date_changed_at && ` · Tenggat diubah ${formatDateTime(documentRequest.due_date_changed_at)}`}
                    </>
                }
                actions={
                    documentRequest.can.updateDueDate &&
                    !isEditingDueDate && (
                        <Button variant="secondary" onClick={() => setIsEditingDueDate(true)}>
                            Ubah tenggat
                        </Button>
                    )
                }
            />

            {isEditingDueDate && (
                <DueDateForm
                    assignmentId={assignment.id}
                    documentRequest={documentRequest}
                    today={today}
                    holidays={holidays}
                    maxReasonLength={maxReasonLength}
                    onDone={() => setIsEditingDueDate(false)}
                />
            )}

            <ul className="flex flex-col gap-4">
                {items.map((item) => (
                    <RequestItemCard key={item.id} item={item} meta={`Format: ${item.formats.join(', ')}`}>
                        {item.file && (
                            <div className="flex flex-wrap items-center gap-2 text-isi">
                                <Link href={`/berkas/${item.file.id}`} className="tautan font-medium break-all">
                                    {item.file.name}
                                </Link>
                                <span className="text-teks-2">
                                    v{item.file.version_number} · {item.file.uploader} · {formatDateTime(item.submitted_at)}
                                </span>
                                <ScanStatusBadge value={item.file.scan_status} label={item.file.scan_status_label} />
                                {item.is_submitted_late && <span className="text-ket text-bahaya">Diunggah terlambat</span>}
                            </div>
                        )}
                        {item.system_note && (
                            <Alert role="note" className="text-isi">
                                <span className="font-medium">Catatan sistem:</span> {item.system_note}
                            </Alert>
                        )}
                        {item.reviewer_note && (
                            <Alert tone="peringatan" role="note" className="text-isi">
                                <span className="font-medium">Catatan auditor:</span> {item.reviewer_note}
                                {item.reviewer && (
                                    <span className="text-ket">
                                        {' '}
                                        · {item.reviewer}, {formatDateTime(item.reviewed_at)}
                                    </span>
                                )}
                            </Alert>
                        )}
                        {item.evidence_file && (
                            <p className="text-isi text-teks-2">
                                Disalin ke 04 Bukti Unit:{' '}
                                <Link href={`/berkas/${item.evidence_file.id}`} className="tautan font-medium break-all">
                                    {item.evidence_file.name}
                                </Link>
                            </p>
                        )}
                        {item.evidence_copy_pending && <p className="text-isi text-peringatan">Salinan ke 04 tertunda. Sistem mencoba ulang secara otomatis.</p>}

                        {item.can_review && <ReviewForm assignmentId={assignment.id} documentRequestId={documentRequest.id} item={item} maxNoteLength={maxNoteLength} />}
                    </RequestItemCard>
                ))}
            </ul>
        </AppLayout>
    );
}
