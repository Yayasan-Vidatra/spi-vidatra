import { Form } from '@inertiajs/react';
import { useState } from 'react';

const inputClass = 'mt-1 w-full rounded-md border px-2 py-1.5 text-sm';
const primaryButton = 'rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50';
const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Makassar' });

function RecordForm({ assignmentId, types, onDone }) {
    const [type, setType] = useState(types[0].value);
    const selected = types.find((option) => option.value === type);

    return (
        <Form action={`/penugasan/${assignmentId}/tindak-lanjut`} method="post" className="mt-3 space-y-2 rounded-md border bg-gray-50 p-3" onSuccess={onDone}>
            {({ errors, processing }) => (
                <>
                    <label className="block text-sm">
                        Jenis
                        <select name="type" value={type} onChange={(event) => setType(event.target.value)} className={inputClass}>
                            {types.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label} ({option.term_label})
                                </option>
                            ))}
                        </select>
                    </label>
                    {type === 'temuan_risiko_tinggi' && (
                        <label className="block text-sm">
                            Judul singkat temuan
                            <input name="title" maxLength={255} className={inputClass} />
                        </label>
                    )}
                    {errors.title && <p className="text-sm text-red-600">{errors.title}</p>}
                    <label className="block text-sm">
                        {selected.delivered_label}
                        <input type="date" name="delivered_on" max={today()} className={inputClass} />
                    </label>
                    {errors.delivered_on && <p className="text-sm text-red-600">{errors.delivered_on}</p>}
                    <div className="flex gap-2">
                        <button type="submit" disabled={processing} className={primaryButton}>
                            Catat
                        </button>
                        <button type="button" onClick={onDone} className="text-sm text-gray-700 underline">
                            Batal
                        </button>
                    </div>
                </>
            )}
        </Form>
    );
}

function EditForm({ assignmentId, followUp, onDone }) {
    return (
        <Form
            action={`/penugasan/${assignmentId}/tindak-lanjut/${followUp.id}`}
            method="patch"
            className="mt-2 space-y-2 rounded-md border bg-gray-50 p-3"
            onSuccess={onDone}
        >
            {({ errors, processing }) => (
                <>
                    {followUp.title !== null && (
                        <label className="block text-sm">
                            Judul singkat temuan
                            <input name="title" defaultValue={followUp.title} maxLength={255} className={inputClass} />
                        </label>
                    )}
                    {errors.title && <p className="text-sm text-red-600">{errors.title}</p>}
                    <label className="block text-sm">
                        {followUp.delivered_label}
                        <input type="date" name="delivered_on" defaultValue={followUp.delivered_on} max={today()} className={inputClass} />
                    </label>
                    {errors.delivered_on && <p className="text-sm text-red-600">{errors.delivered_on}</p>}
                    <label className="block text-sm">
                        Alasan perubahan (wajib, tercatat di log)
                        <textarea name="reason" rows={2} maxLength={500} className={inputClass} />
                    </label>
                    {errors.reason && <p className="text-sm text-red-600">{errors.reason}</p>}
                    <div className="flex gap-2">
                        <button type="submit" disabled={processing} className={primaryButton}>
                            Simpan
                        </button>
                        <button type="button" onClick={onDone} className="text-sm text-gray-700 underline">
                            Batal
                        </button>
                    </div>
                </>
            )}
        </Form>
    );
}

function CompleteForm({ assignmentId, followUp, onDone }) {
    return (
        <Form
            action={`/penugasan/${assignmentId}/tindak-lanjut/${followUp.id}/selesai`}
            method="post"
            className="mt-2 space-y-2 rounded-md border bg-gray-50 p-3"
            onSuccess={onDone}
        >
            {({ errors, processing }) => (
                <>
                    <label className="block text-sm">
                        Tanggal selesai
                        <input type="date" name="completed_on" defaultValue={today()} min={followUp.delivered_on} max={today()} className={inputClass} />
                    </label>
                    {errors.completed_on && <p className="text-sm text-red-600">{errors.completed_on}</p>}
                    <div className="flex gap-2">
                        <button type="submit" disabled={processing} className={primaryButton}>
                            Tandai selesai
                        </button>
                        <button type="button" onClick={onDone} className="text-sm text-gray-700 underline">
                            Batal
                        </button>
                    </div>
                </>
            )}
        </Form>
    );
}

/**
 * Tindak lanjut bertenggat Piagam (F-21): Kepala SPI mencatat tanggal penyampaian, mengubahnya dengan alasan, dan
 * menandai selesai; yang melewati tenggat diteruskan ke Dewan Pengawas setiap pagi hari kerja.
 */
export default function FollowUpPanel({ assignmentId, followUps, types, canManage }) {
    const [open, setOpen] = useState(null);

    return (
        <section className="rounded-lg border bg-white p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-semibold">Tindak lanjut (tenggat Piagam)</h2>
                {canManage && open !== 'new' && (
                    <button type="button" onClick={() => setOpen('new')} className="rounded-md border px-3 py-1 text-sm font-medium hover:bg-gray-100">
                        Catat tindak lanjut
                    </button>
                )}
            </div>
            <p className="mt-1 text-xs text-gray-600">
                Tanggapan rancangan LHA 10 hari kerja, rencana aksi 30 hari kalender sejak LHA final, dan temuan berisiko tinggi 10 hari kerja sejak
                disampaikan ke unit. Yang belum selesai sesudah tenggat diteruskan ke Dewan Pengawas.
            </p>
            {open === 'new' && <RecordForm assignmentId={assignmentId} types={types} onDone={() => setOpen(null)} />}

            {followUps.length === 0 ? (
                <p className="mt-3 text-sm text-gray-600">Belum ada tindak lanjut yang dicatat.</p>
            ) : (
                <ul className="mt-3 divide-y border-t text-sm">
                    {followUps.map((followUp) => (
                        <li key={followUp.id} className="py-2">
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p className="font-medium">{followUp.label}</p>
                                    <p className="text-xs text-gray-600">
                                        {followUp.delivered_label} {followUp.delivered_on} · tenggat {followUp.due_on} ({followUp.term_label})
                                    </p>
                                    <p className="text-xs">
                                        {followUp.completed_on ? (
                                            <span className="text-green-700">Selesai {followUp.completed_on}</span>
                                        ) : followUp.is_overdue ? (
                                            <span className="text-red-700">
                                                Melewati tenggat{followUp.is_escalated && ', diteruskan ke Dewan Pengawas'}
                                            </span>
                                        ) : (
                                            <span className="text-gray-600">Berjalan</span>
                                        )}
                                    </p>
                                </div>
                                {canManage && !followUp.completed_on && (
                                    <div className="flex gap-3 text-xs">
                                        <button type="button" onClick={() => setOpen(`edit-${followUp.id}`)} className="underline">
                                            Ubah tanggal
                                        </button>
                                        <button type="button" onClick={() => setOpen(`done-${followUp.id}`)} className="underline">
                                            Tandai selesai
                                        </button>
                                    </div>
                                )}
                            </div>
                            {open === `edit-${followUp.id}` && <EditForm assignmentId={assignmentId} followUp={followUp} onDone={() => setOpen(null)} />}
                            {open === `done-${followUp.id}` && <CompleteForm assignmentId={assignmentId} followUp={followUp} onDone={() => setOpen(null)} />}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
