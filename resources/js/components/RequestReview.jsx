import { Form } from '@inertiajs/react';
import Alert from './Alert';
import Button from './Button';
import Field, { Radio, Textarea } from './Field';
import { formatDateTime } from './fileFormat';

/**
 * Hasil periksa satu dokumen (US-44): Diterima atau Perlu Perbaikan dengan catatan wajib. Nonaktif selama berkas masih
 * menunggu pindai; server menolaknya juga.
 */
export function ReviewForm({ roomUrl, item, maxNoteLength, onDone }) {
    const isDisabled = item.review_waits_for_scan;

    return (
        <Form action={`${roomUrl}/dokumen/${item.id}/periksa`} method="post" options={{ preserveScroll: true }} onSuccess={onDone}>
            {({ errors, processing }) => (
                <fieldset disabled={isDisabled || processing} className="flex min-w-0 flex-col gap-3 disabled:opacity-60">
                    <legend className="sr-only">Hasil periksa</legend>
                    <input type="hidden" name="version_id" value={item.version_id ?? ''} />
                    <div className="flex flex-wrap gap-x-5">
                        <Radio name="result" value="diterima" label="Diterima" />
                        <Radio name="result" value="perlu_perbaikan" label="Perlu Perbaikan" />
                    </div>
                    {errors.result && <Alert>{errors.result}</Alert>}
                    <Field label="Catatan (wajib)" error={errors.note}>
                        <Textarea name="note" rows={3} maxLength={maxNoteLength} />
                    </Field>
                    {errors.version_id && <Alert>{errors.version_id}</Alert>}
                    <p className="text-ket leading-normal text-teks-3">
                        {isDisabled ? 'Berkas belum bisa diperiksa sampai dinyatakan bersih oleh antivirus.' : 'Dokumen yang Diterima terkunci untuk unit.'}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" size="sm">
                            Simpan hasil periksa
                        </Button>
                        <Button size="sm" variant="secondary" onClick={onDone}>
                            Batal
                        </Button>
                    </div>
                </fieldset>
            )}
        </Form>
    );
}

/**
 * Catatan sistem dan catatan auditor satu dokumen.
 */
export function ReviewNotes({ item }) {
    return (
        <>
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
        </>
    );
}
