import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import Button from '../../components/Button';
import Card, { CardHeader, FormPanel } from '../../components/Card';
import EmptyState from '../../components/EmptyState';
import Field, { Textarea } from '../../components/Field';
import { formatDateTime } from '../../components/fileFormat';
import PageHeader from '../../components/PageHeader';
import AppLayout from '../../layouts/AppLayout';

function RevokeForm({ userId, sessionKey, label, onCancel }) {
    return (
        <Form action={`/sesi-aktif/${userId}/cabut`} method="post" onSuccess={onCancel}>
            {({ errors, processing }) => (
                <FormPanel>
                    {sessionKey && <input type="hidden" name="session_key" value={sessionKey} />}
                    <Field label="Alasan (wajib, tercatat di log dan diperingatkan ke Dewan Pengawas dan tim SPI)" error={errors.reason}>
                        <Textarea name="reason" rows={2} maxLength={500} />
                    </Field>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" size="sm" variant="danger-outline" disabled={processing}>
                            {label}
                        </Button>
                        <Button size="sm" variant="secondary" onClick={onCancel}>
                            Batal
                        </Button>
                    </div>
                </FormPanel>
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
            <PageHeader
                title="Sesi Aktif"
                description="Sesi yang aktif dalam 30 menit terakhir. Pengguna yang sesinya dicabut harus masuk lagi dengan Google dan 2FA. Pencabutan tercatat di log audit dan diperingatkan ke Dewan Pengawas dan tim SPI."
            />

            {users.length === 0 && <EmptyState description="Tidak ada sesi aktif." />}

            {users.map((user) => {
                const revocable = user.sessions.filter((session) => !session.is_current);

                return (
                    <Card key={user.id}>
                        <CardHeader
                            title={
                                <span className="flex flex-col gap-0.5">
                                    {user.name}
                                    <span className="text-ket font-normal break-all text-teks-3">
                                        {user.email}
                                        {user.roles && ` · ${user.roles}`}
                                    </span>
                                </span>
                            }
                            actions={
                                revocable.length > 0 && (
                                    <Button size="sm" variant="danger-outline" onClick={() => setOpen(`user-${user.id}`)}>
                                        Cabut semua sesi
                                    </Button>
                                )
                            }
                        />
                        {open === `user-${user.id}` && (
                            <div className="px-6 pb-4 max-md:px-4">
                                <RevokeForm userId={user.id} label={`Cabut ${revocable.length} sesi`} onCancel={() => setOpen(null)} />
                            </div>
                        )}
                        <ul className="divide-y divide-garis-dalam border-t border-garis-dalam text-isi">
                            {user.sessions.map((session) => (
                                <li key={session.key} className="flex flex-col gap-3 px-6 py-3.5 max-md:px-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <p title={session.user_agent ?? ''} className="min-w-0 break-words">
                                            {session.device} · IP {session.ip_address ?? '-'} · aktif terakhir {formatDateTime(session.last_activity)}
                                            {session.is_current && <span className="ml-2 text-ket text-teks-3">(sesi Anda sekarang)</span>}
                                        </p>
                                        {!session.is_current && (
                                            <button type="button" onClick={() => setOpen(session.key)} className="min-h-8 cursor-pointer text-isi font-medium text-bahaya hover:underline">
                                                Cabut
                                            </button>
                                        )}
                                    </div>
                                    {open === session.key && <RevokeForm userId={user.id} sessionKey={session.key} label="Cabut sesi ini" onCancel={() => setOpen(null)} />}
                                </li>
                            ))}
                        </ul>
                    </Card>
                );
            })}
        </AppLayout>
    );
}
