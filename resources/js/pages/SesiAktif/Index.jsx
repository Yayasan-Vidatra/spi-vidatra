import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime } from '../../components/fileFormat';
import AppLayout from '../../layouts/AppLayout';

const inputClass = 'w-full rounded-md border px-2 py-1.5 text-sm';

function RevokeForm({ userId, sessionKey, label, onCancel }) {
    return (
        <Form action={`/sesi-aktif/${userId}/cabut`} method="post" className="mt-2 space-y-2 rounded-md border bg-gray-50 p-3" onSuccess={onCancel}>
            {({ errors, processing }) => (
                <>
                    {sessionKey && <input type="hidden" name="session_key" value={sessionKey} />}
                    <label className="block text-sm">
                        Alasan (wajib, tercatat di log dan diperingatkan ke Dewan Pengawas dan tim SPI)
                        <textarea name="reason" rows={2} maxLength={500} className={`mt-1 ${inputClass}`} />
                    </label>
                    {errors.reason && <p className="text-sm text-red-600">{errors.reason}</p>}
                    <div className="flex gap-2">
                        <button
                            type="submit"
                            disabled={processing}
                            className="rounded-md bg-red-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-600 disabled:opacity-50"
                        >
                            {label}
                        </button>
                        <button type="button" onClick={onCancel} className="rounded-md border px-3 py-1.5 text-sm">
                            Batal
                        </button>
                    </div>
                </>
            )}
        </Form>
    );
}

/**
 * Sesi Aktif (US-04) untuk Dewan Pengawas: sesi yang masih berlaku per pengguna, dicabut satu per satu atau semuanya
 * dengan alasan wajib. Sesi yang sedang Anda pakai tidak bisa dicabut.
 */
export default function Index({ users }) {
    const [open, setOpen] = useState(null);

    return (
        <AppLayout>
            <Head title="Sesi Aktif" />
            <h1 className="text-2xl font-semibold">Sesi Aktif</h1>
            <p className="mt-1 text-sm text-gray-600">
                Sesi yang aktif dalam 30 menit terakhir. Pengguna yang sesinya dicabut harus masuk lagi dengan Google dan 2FA. Pencabutan tercatat di
                log audit dan diperingatkan ke Dewan Pengawas dan tim SPI.
            </p>

            {users.length === 0 && <p className="mt-6 text-sm text-gray-500">Tidak ada sesi aktif.</p>}

            <ul className="mt-6 space-y-4">
                {users.map((user) => {
                    const revocable = user.sessions.filter((session) => !session.is_current);

                    return (
                        <li key={user.id} className="rounded-lg border bg-white p-4 text-sm">
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p className="font-medium">{user.name}</p>
                                    <p className="text-xs text-gray-500">
                                        {user.email}
                                        {user.roles && ` · ${user.roles}`}
                                    </p>
                                </div>
                                {revocable.length > 0 && (
                                    <button
                                        type="button"
                                        onClick={() => setOpen(`user-${user.id}`)}
                                        className="rounded-md border border-red-300 px-3 py-1 text-xs font-medium text-red-700 hover:bg-red-50"
                                    >
                                        Cabut semua sesi
                                    </button>
                                )}
                            </div>
                            {open === `user-${user.id}` && (
                                <RevokeForm userId={user.id} label={`Cabut ${revocable.length} sesi`} onCancel={() => setOpen(null)} />
                            )}
                            <ul className="mt-3 divide-y border-t">
                                {user.sessions.map((session) => (
                                    <li key={session.key} className="py-2">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p title={session.user_agent ?? ''}>
                                                {session.device} · IP {session.ip_address ?? '-'} · aktif terakhir {formatDateTime(session.last_activity)}
                                                {session.is_current && <span className="ml-2 text-xs text-gray-500">(sesi Anda sekarang)</span>}
                                            </p>
                                            {!session.is_current && (
                                                <button
                                                    type="button"
                                                    onClick={() => setOpen(session.key)}
                                                    className="text-xs font-medium text-red-700 hover:underline"
                                                >
                                                    Cabut
                                                </button>
                                            )}
                                        </div>
                                        {open === session.key && (
                                            <RevokeForm userId={user.id} sessionKey={session.key} label="Cabut sesi ini" onCancel={() => setOpen(null)} />
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </li>
                    );
                })}
            </ul>
        </AppLayout>
    );
}
