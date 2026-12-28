import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Person } from '../../components/Avatar';
import Badge from '../../components/Badge';
import Button from '../../components/Button';
import Card from '../../components/Card';
import EmptyState from '../../components/EmptyState';
import Field, { Textarea } from '../../components/Field';
import { formatDateTime } from '../../components/fileFormat';
import { DialogForm } from '../../components/FolderContents';
import Ikon from '../../components/Ikon';
import Modal from '../../components/Modal';
import PageHeader from '../../components/PageHeader';
import AppLayout from '../../layouts/AppLayout';

/**
 * Satu sesi pengguna: perangkat, alamat IP, dan kapan terakhir dipakai.
 */
function SessionRow({ session, userName, onRevoke }) {
    return (
        <li className="flex items-center gap-3.5 px-5 py-3.5 max-md:px-4">
            <span className="text-teks-3">
                <Ikon name="laptop" size={22} />
            </span>
            <span title={session.user_agent ?? ''} className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="flex flex-wrap items-center gap-2 text-isi font-semibold break-words">
                    {session.device}
                    {session.is_current && <Badge tone="sukses">Sesi Anda sekarang</Badge>}
                </span>
                <span className="text-ket text-teks-3">
                    IP {session.ip_address ?? '-'} · aktif terakhir {formatDateTime(session.last_activity)}
                </span>
            </span>
            {!session.is_current && (
                <Button size="sm" variant="ghost" className="px-3 text-bahaya" aria-label={`Cabut sesi ${userName}, ${session.device}`} onClick={onRevoke}>
                    Cabut
                </Button>
            )}
        </li>
    );
}

/**
 * Sesi Aktif (US-04) untuk Dewan Pengawas: sesi yang masih berlaku per pengguna, dicabut satu per satu atau semuanya
 * dengan alasan wajib. Sesi yang sedang Anda pakai tidak bisa dicabut.
 */
export default function Index({ users }) {
    const [revoked, setRevoked] = useState(null);
    const close = () => setRevoked(null);

    return (
        <AppLayout>
            <Head title="Sesi Aktif" />
            <PageHeader
                title="Sesi Aktif"
                description="Yang sedang masuk dalam 30 menit terakhir. Pengguna yang sesinya dicabut harus masuk lagi dengan Google dan 2FA."
            />

            {users.length === 0 && <EmptyState inset icon="laptop" description="Tidak ada sesi aktif." />}

            <div className="grid items-start gap-5 xl:grid-cols-2">
                {users.map((user) => {
                    const revocable = user.sessions.filter((session) => !session.is_current);

                    return (
                        <Card key={user.id}>
                            <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4 max-md:px-4">
                                <h2 className="min-w-0">
                                    <Person name={user.name} detail={[user.email, user.roles].filter(Boolean).join(' · ')} />
                                </h2>
                                {revocable.length > 1 && (
                                    <Button size="sm" variant="danger-outline" aria-label={`Cabut semua sesi ${user.name}`} onClick={() => setRevoked({ user, count: revocable.length })}>
                                        Cabut semua
                                    </Button>
                                )}
                            </div>
                            <ul className="divide-y divide-garis-dalam border-t border-garis-dalam">
                                {user.sessions.map((session) => (
                                    <SessionRow key={session.key} session={session} userName={user.name} onRevoke={() => setRevoked({ user, session })} />
                                ))}
                            </ul>
                        </Card>
                    );
                })}
            </div>

            <Modal open={revoked !== null} onClose={close} title={revoked?.session ? 'Cabut sesi ini?' : 'Cabut semua sesi?'}>
                {revoked && (
                    <DialogForm action={`/sesi-aktif/${revoked.user.id}/cabut`} method="post" submitLabel={revoked.session ? 'Ya, cabut' : `Ya, cabut ${revoked.count} sesi`} danger onDone={close}>
                        {revoked.session && <input type="hidden" name="session_key" value={revoked.session.key} />}
                        <p className="text-isi leading-normal break-words text-teks-2">
                            {revoked.user.name}
                            {revoked.session && `, ${revoked.session.device}`} harus masuk lagi. Pencabutan tercatat di log audit dan diperingatkan ke Dewan Pengawas dan tim SPI.
                        </p>
                        <Field label="Alasan (wajib)">
                            <Textarea name="reason" rows={2} maxLength={500} />
                        </Field>
                    </DialogForm>
                )}
            </Modal>
        </AppLayout>
    );
}
