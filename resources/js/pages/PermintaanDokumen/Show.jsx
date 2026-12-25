import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import Badge from '../../components/Badge';
import Button, { buttonClass } from '../../components/Button';
import Card, { FormPanel } from '../../components/Card';
import DueDate from '../../components/DueDate';
import DueDateWarning from '../../components/DueDateWarning';
import Field, { Input, Textarea } from '../../components/Field';
import PageHeader from '../../components/PageHeader';
import { UnitBadge } from '../../components/Penanda';
import RequestProgress from '../../components/RequestProgress';
import AppLayout from '../../layouts/AppLayout';

/**
 * Ubah tenggat (US-18) untuk semua unit: tanggal baru dan alasan wajib, yang dicatat di log dan dikirim ke PIC.
 */
function DueDateForm({ batch, today, holidays, maxReasonLength, onDone }) {
    const [dueDate, setDueDate] = useState(batch.due_date);

    return (
        <Form action={`/permintaan-dokumen/${batch.id}/tenggat`} method="patch" onSuccess={onDone} className="max-w-[560px]">
            {({ errors, processing }) => (
                <FormPanel>
                    <fieldset disabled={processing} className="flex min-w-0 flex-col gap-3">
                        <legend className="sr-only">Ubah tenggat</legend>
                        <p aria-hidden="true" className="text-isi font-semibold">
                            Ubah tenggat
                        </p>
                        <Field label="Tenggat baru untuk semua unit" error={errors.due_date}>
                            <Input name="due_date" type="date" min={today} defaultValue={batch.due_date} onChange={(event) => setDueDate(event.target.value)} />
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

function RoomCard({ room }) {
    const body = (
        <>
            <span className="flex items-center gap-3">
                <UnitBadge unit={room.unit} besar hias />
                <span className="flex min-w-0 flex-1 flex-col">
                    <span className="text-judul font-bold break-words">{room.unit}</span>
                    <span className="text-ket text-teks-3">{room.divisions.join(', ')}</span>
                </span>
                <Badge tone={room.status === 'selesai' ? 'sukses' : 'netral'} size="md">
                    {room.status_label}
                </Badge>
            </span>
            <RequestProgress progress={room.progress} />
            {!room.has_handler && <span className="text-ket text-peringatan">Belum ada PIC aktif untuk bidang yang diminta.</span>}
            {!room.url && <span className="text-ket text-teks-3">Isinya Rahasia. Anda hanya bisa melihat jumlahnya.</span>}
        </>
    );
    const className = 'flex h-full flex-col gap-3 px-6 py-5 max-md:p-4';

    return (
        <Card as="li">
            {room.url ? (
                <Link href={room.url} className={`${className} rounded-kartu text-teks hover:bg-permukaan-redup`}>
                    {body}
                </Link>
            ) : (
                <div className={className}>{body}</div>
            )}
        </Card>
    );
}

/**
 * H-17 satu permintaan: kartu per unit dengan jumlah diterima, perlu perbaikan, terlambat, atau belum ada unggahan (US-39).
 */
export default function Show({ batch, rooms, maxReasonLength, today, holidays, can }) {
    const [isEditingDueDate, setIsEditingDueDate] = useState(false);

    return (
        <AppLayout rapat>
            <Head title={batch.name} />
            <PageHeader
                breadcrumb={[{ label: 'Permintaan Dokumen', href: '/permintaan-dokumen' }, { label: batch.name }]}
                title={batch.name}
                description={
                    <>
                        Tenggat <DueDate date={batch.due_date} isPastDue={batch.is_past_due} status={batch.status} /> · Dibuat oleh {batch.creator} · {batch.status_label}
                        {batch.assignment && (
                            <>
                                {' '}
                                · Penugasan{' '}
                                {batch.assignment.url ? (
                                    <Link href={batch.assignment.url} className="tautan break-words">
                                        {batch.assignment.code}
                                    </Link>
                                ) : (
                                    batch.assignment.code
                                )}
                            </>
                        )}
                        {batch.description && <span className="mt-1 block whitespace-pre-line">{batch.description}</span>}
                    </>
                }
                actions={
                    !isEditingDueDate && (
                        <>
                            {can.viewReport && (
                                <Link href={`/permintaan-dokumen/${batch.id}/laporan`} className={buttonClass({ variant: 'tint' })}>
                                    Lihat laporan
                                </Link>
                            )}
                            {can.conduct && (
                                <Button variant="secondary" onClick={() => setIsEditingDueDate(true)}>
                                    Ubah tenggat
                                </Button>
                            )}
                            {can.conduct && !batch.is_past_due && (
                                <Link href={`/permintaan-dokumen/${batch.id}/tambah`} className={buttonClass({ variant: 'secondary' })}>
                                    Tambah unit atau dokumen
                                </Link>
                            )}
                        </>
                    )
                }
            />

            {batch.is_read_only && (
                <Alert tone="netral" role="note" className="text-isi">
                    Penugasan terkait sudah ditutup, jadi permintaan ini hanya bisa dibaca.
                </Alert>
            )}
            {can.conduct && batch.is_past_due && (
                <Alert tone="peringatan" role="note" className="text-isi">
                    Tenggat sudah lewat. Perpanjang tenggatnya dulu bila ingin menambah unit, bidang, atau dokumen.
                </Alert>
            )}
            {isEditingDueDate && <DueDateForm batch={batch} today={today} holidays={holidays} maxReasonLength={maxReasonLength} onDone={() => setIsEditingDueDate(false)} />}

            <ul className="grid gap-4 md:grid-cols-2">
                {rooms.map((room) => (
                    <RoomCard key={room.id} room={room} />
                ))}
            </ul>
        </AppLayout>
    );
}
