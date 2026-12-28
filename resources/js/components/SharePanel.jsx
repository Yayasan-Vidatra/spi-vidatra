import { Form } from '@inertiajs/react';
import { useState } from 'react';
import Alert from './Alert';
import Button from './Button';
import Field, { Checkbox, Input, Select } from './Field';
import { formatDate } from './fileFormat';

function ShareForm({ sharing, onDone }) {
    const { recipients } = sharing;
    const [recipientType, setRecipientType] = useState('pengguna');
    const [userId, setUserId] = useState('');
    const [roleValue, setRoleValue] = useState('');

    const selectedUser = recipients.users.find((user) => String(user.id) === userId);
    const selectedRole = recipients.roles.find((role) => role.value === roleValue);
    const isOutsideSpi =
        (recipientType === 'pengguna' && selectedUser?.is_outside_spi) ||
        (recipientType === 'peran' && selectedRole?.is_outside_spi) ||
        recipientType === 'unit';

    return (
        <Form action={sharing.url} method="post" className="flex flex-col gap-3 border-t border-garis-dalam pt-4" resetOnSuccess onSuccess={onDone}>
            {({ errors, processing }) => (
                <>
                    <Field label="Penerima">
                        <Select name="recipient_type" value={recipientType} onChange={(event) => setRecipientType(event.target.value)}>
                            <option value="pengguna">Pengguna</option>
                            <option value="peran">Peran</option>
                            {recipients.units.length > 0 && <option value="unit">Semua PIC satu unit</option>}
                        </Select>
                    </Field>

                    {recipientType === 'pengguna' && (
                        <Select name="recipient_user_id" value={userId} onChange={(event) => setUserId(event.target.value)} aria-label="Pengguna">
                            <option value="" disabled>
                                Pilih pengguna
                            </option>
                            {recipients.users.map((user) => (
                                <option key={user.id} value={user.id}>
                                    {user.name} · {user.role}
                                </option>
                            ))}
                        </Select>
                    )}
                    {recipientType === 'peran' && (
                        <Select name="recipient_role" value={roleValue} onChange={(event) => setRoleValue(event.target.value)} aria-label="Peran">
                            <option value="" disabled>
                                Pilih peran
                            </option>
                            {recipients.roles.map((role) => (
                                <option key={role.value} value={role.value}>
                                    Semua {role.label}
                                </option>
                            ))}
                        </Select>
                    )}
                    {recipientType === 'unit' && (
                        <>
                            <Select name="recipient_unit_id" defaultValue="" aria-label="Unit">
                                <option value="" disabled>
                                    Pilih unit
                                </option>
                                {recipients.units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>
                                        {unit.name}
                                    </option>
                                ))}
                            </Select>
                            <p className="text-ket leading-normal text-teks-3">PIC yang ditambahkan ke unit ini belakangan ikut mendapat akses sampai tanggal kedaluwarsa.</p>
                        </>
                    )}
                    {recipientType === 'peran' && (
                        <p className="text-ket leading-normal text-teks-3">Pemegang peran ini yang ditambahkan belakangan ikut mendapat akses sampai tanggal kedaluwarsa.</p>
                    )}
                    {(errors.recipient_type || errors.recipient_user_id || errors.recipient_role || errors.recipient_unit_id) && (
                        <Alert>{errors.recipient_type || errors.recipient_user_id || errors.recipient_role || errors.recipient_unit_id}</Alert>
                    )}

                    <div className="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-3">
                        <Field label="Hak" error={errors.permission}>
                            <Select name="permission" defaultValue="baca">
                                <option value="baca">Baca</option>
                                {!isOutsideSpi && <option value="unggah">Unggah</option>}
                                {!isOutsideSpi && <option value="kelola">Kelola</option>}
                            </Select>
                        </Field>
                        <Field label="Berlaku sampai (wajib)" error={errors.expires_on}>
                            <Input type="date" name="expires_on" min={sharing.today} />
                        </Field>
                    </div>

                    {recipientType === 'pengguna' && selectedUser?.is_guest_reviewer && <Checkbox name="allow_download" value="1" label="Izinkan unduh" />}

                    {isOutsideSpi && (
                        <p className="text-ket leading-normal text-teks-3">
                            Penerima di luar tim SPI hanya membaca di browser tanpa unduh atau cetak.
                            {sharing.needs_approval_outside_spi && ' Karena berlabel Rahasia, akses aktif setelah disetujui Dewan Pengawas.'}
                        </p>
                    )}

                    <Button type="submit" size="sm" className="self-start" disabled={processing}>
                        Bagikan
                    </Button>
                </>
            )}
        </Form>
    );
}

/**
 * Panel Bagikan untuk folder (H-05) dan berkas (H-06), US-19: daftar share yang masih berjalan dan formulir berbagi.
 * `kartu` untuk panel yang berdiri sendiri sebagai kartu (H-06); tanpanya, panel di dalam kartu folder.
 */
export default function SharePanel({ sharing, kartu = false }) {
    const [isOpen, setIsOpen] = useState(false);

    if (!sharing) {
        return null;
    }

    return (
        <section
            className={`flex min-w-0 flex-col gap-3 border border-garis ${kartu ? 'rounded-kartu bg-permukaan px-6 py-5 max-md:p-4' : 'rounded-kontrol p-4 max-md:p-3'}`}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                {kartu ? <h2 className="text-judul font-semibold">Dibagikan</h2> : <h3 className="text-isi font-semibold">Dibagikan</h3>}
                <Button variant="ghost" aria-expanded={isOpen} onClick={() => setIsOpen((current) => !current)}>
                    {isOpen ? 'Tutup' : 'Bagikan'}
                </Button>
            </div>

            {sharing.shares.length === 0 ? (
                <p className="text-isi text-teks-3">Belum dibagikan.</p>
            ) : (
                <ul className="flex flex-col divide-y divide-garis-dalam text-isi">
                    {sharing.shares.map((share) => (
                        <li key={share.id} className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1 py-2.5 first:pt-0">
                            <span className="flex min-w-0 flex-col gap-0.5">
                                <span className="font-medium break-words">{share.recipient}</span>
                                <span className="text-ket text-teks-3">
                                    {share.permission_label}
                                    {share.allow_download && ' · boleh unduh'} · sampai {formatDate(share.expires_on)} · {share.status_label} · oleh {share.shared_by}
                                </span>
                            </span>
                            {share.can_revoke && (
                                <Form action={`/bagikan/${share.id}`} method="delete">
                                    {({ processing }) => (
                                        <button type="submit" disabled={processing} className="min-h-8 cursor-pointer text-isi font-medium text-bahaya hover:underline">
                                            {share.status === 'menunggu' ? 'Batalkan pengajuan' : 'Cabut akses'}
                                        </button>
                                    )}
                                </Form>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {isOpen && <ShareForm sharing={sharing} onDone={() => setIsOpen(false)} />}
        </section>
    );
}
