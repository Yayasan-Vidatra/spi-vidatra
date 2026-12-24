import { Form } from '@inertiajs/react';
import { useState } from 'react';
import Badge from './Badge';
import Button from './Button';
import Card, { CardHeader, FormPanel } from './Card';
import Field, { Input, Select, Textarea } from './Field';
import { formatDate } from './fileFormat';

const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Makassar' });

function FormButtons({ processing, label, onCancel }) {
    return (
        <div className="flex flex-wrap gap-2">
            <Button type="submit" size="sm" disabled={processing}>
                {label}
            </Button>
            <Button size="sm" variant="secondary" onClick={onCancel}>
                Batal
            </Button>
        </div>
    );
}

function RecordForm({ assignmentId, types, onDone }) {
    const [type, setType] = useState(types[0].value);
    const selected = types.find((option) => option.value === type);

    return (
        <Form action={`/penugasan/${assignmentId}/tindak-lanjut`} method="post" onSuccess={onDone}>
            {({ errors, processing }) => (
                <FormPanel>
                    <Field label="Jenis">
                        <Select name="type" value={type} onChange={(event) => setType(event.target.value)}>
                            {types.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label} ({option.term_label})
                                </option>
                            ))}
                        </Select>
                    </Field>
                    {type === 'temuan_risiko_tinggi' && (
                        <Field label="Judul singkat temuan" error={errors.title}>
                            <Input name="title" maxLength={255} />
                        </Field>
                    )}
                    <Field label={selected.delivered_label} error={errors.delivered_on}>
                        <Input type="date" name="delivered_on" max={today()} />
                    </Field>
                    <FormButtons processing={processing} label="Catat" onCancel={onDone} />
                </FormPanel>
            )}
        </Form>
    );
}

function EditForm({ assignmentId, followUp, onDone }) {
    return (
        <Form action={`/penugasan/${assignmentId}/tindak-lanjut/${followUp.id}`} method="patch" onSuccess={onDone}>
            {({ errors, processing }) => (
                <FormPanel>
                    {followUp.title !== null && (
                        <Field label="Judul singkat temuan" error={errors.title}>
                            <Input name="title" defaultValue={followUp.title} maxLength={255} />
                        </Field>
                    )}
                    <Field label={followUp.delivered_label} error={errors.delivered_on}>
                        <Input type="date" name="delivered_on" defaultValue={followUp.delivered_on} max={today()} />
                    </Field>
                    <Field label="Alasan perubahan (wajib, tercatat di log)" error={errors.reason}>
                        <Textarea name="reason" rows={2} maxLength={500} />
                    </Field>
                    <FormButtons processing={processing} label="Simpan" onCancel={onDone} />
                </FormPanel>
            )}
        </Form>
    );
}

function CompleteForm({ assignmentId, followUp, onDone }) {
    return (
        <Form action={`/penugasan/${assignmentId}/tindak-lanjut/${followUp.id}/selesai`} method="post" onSuccess={onDone}>
            {({ errors, processing }) => (
                <FormPanel>
                    <Field label="Tanggal selesai" error={errors.completed_on}>
                        <Input type="date" name="completed_on" defaultValue={today()} min={followUp.delivered_on} max={today()} />
                    </Field>
                    <FormButtons processing={processing} label="Tandai selesai" onCancel={onDone} />
                </FormPanel>
            )}
        </Form>
    );
}

function StatusBadge({ followUp }) {
    if (followUp.completed_on) {
        return <Badge tone="sukses">Selesai {formatDate(followUp.completed_on)}</Badge>;
    }

    if (followUp.is_overdue) {
        return <Badge tone="bahaya">Melewati tenggat{followUp.is_escalated && ', diteruskan ke Dewan Pengawas'}</Badge>;
    }

    return <Badge tone="netral">Berjalan</Badge>;
}

/**
 * Tindak lanjut bertenggat Piagam (F-21): Kepala SPI mencatat tanggal penyampaian, mengubahnya dengan alasan, dan
 * menandai selesai; yang melewati tenggat diteruskan ke Dewan Pengawas setiap pagi hari kerja.
 */
export default function FollowUpPanel({ assignmentId, followUps, types, canManage }) {
    const [open, setOpen] = useState(null);

    return (
        <Card padded>
            <CardHeader
                inset
                title="Tindak lanjut (tenggat Piagam)"
                actions={
                    canManage &&
                    open !== 'new' && (
                        <Button variant="ghost" onClick={() => setOpen('new')}>
                            Catat tindak lanjut
                        </Button>
                    )
                }
            />
            <p className="text-ket leading-normal text-teks-3">
                Tanggapan rancangan LHA 10 hari kerja, rencana aksi 30 hari kalender sejak LHA final, dan temuan berisiko tinggi 10 hari kerja sejak disampaikan ke unit. Yang belum
                selesai sesudah tenggat diteruskan ke Dewan Pengawas.
            </p>
            {open === 'new' && <RecordForm assignmentId={assignmentId} types={types} onDone={() => setOpen(null)} />}

            {followUps.length === 0 ? (
                <p className="text-isi text-teks-3">Belum ada tindak lanjut yang dicatat.</p>
            ) : (
                <ul className="flex flex-col divide-y divide-garis-dalam border-t border-garis-dalam text-isi">
                    {followUps.map((followUp) => (
                        <li key={followUp.id} className="flex flex-col gap-3 py-3">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <span className="flex min-w-0 flex-col gap-0.5">
                                    <span className="font-medium">{followUp.label}</span>
                                    <span className="text-ket text-teks-3">
                                        {followUp.delivered_label} {formatDate(followUp.delivered_on)} · tenggat {formatDate(followUp.due_on)} ({followUp.term_label})
                                    </span>
                                </span>
                                <StatusBadge followUp={followUp} />
                            </div>
                            {canManage && !followUp.completed_on && (
                                <div className="flex flex-wrap gap-4">
                                    <Button variant="ghost" onClick={() => setOpen(`edit-${followUp.id}`)}>
                                        Ubah tanggal
                                    </Button>
                                    <Button variant="ghost" onClick={() => setOpen(`done-${followUp.id}`)}>
                                        Tandai selesai
                                    </Button>
                                </div>
                            )}
                            {open === `edit-${followUp.id}` && <EditForm assignmentId={assignmentId} followUp={followUp} onDone={() => setOpen(null)} />}
                            {open === `done-${followUp.id}` && <CompleteForm assignmentId={assignmentId} followUp={followUp} onDone={() => setOpen(null)} />}
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}
