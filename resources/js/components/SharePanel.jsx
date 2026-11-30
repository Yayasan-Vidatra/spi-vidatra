import { Form } from '@inertiajs/react';
import { useState } from 'react';

const inputClass = 'w-full rounded-md border px-2 py-1.5 text-sm';
const primaryButton = 'rounded-md bg-gray-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50';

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
        <Form action={sharing.url} method="post" className="mt-3 space-y-3 border-t pt-3" resetOnSuccess onSuccess={onDone}>
            {({ errors, processing }) => (
                <>
                    <label className="block text-sm">
                        Penerima
                        <select
                            name="recipient_type"
                            value={recipientType}
                            onChange={(event) => setRecipientType(event.target.value)}
                            className={`mt-1 ${inputClass}`}
                        >
                            <option value="pengguna">Pengguna</option>
                            <option value="peran">Peran</option>
                            {recipients.units.length > 0 && <option value="unit">Semua PIC satu unit</option>}
                        </select>
                    </label>

                    {recipientType === 'pengguna' && (
                        <select name="recipient_user_id" value={userId} onChange={(event) => setUserId(event.target.value)} className={inputClass} aria-label="Pengguna">
                            <option value="" disabled>
                                Pilih pengguna
                            </option>
                            {recipients.users.map((user) => (
                                <option key={user.id} value={user.id}>
                                    {user.name} · {user.role}
                                </option>
                            ))}
                        </select>
                    )}
                    {recipientType === 'peran' && (
                        <select name="recipient_role" value={roleValue} onChange={(event) => setRoleValue(event.target.value)} className={inputClass} aria-label="Peran">
                            <option value="" disabled>
                                Pilih peran
                            </option>
                            {recipients.roles.map((role) => (
                                <option key={role.value} value={role.value}>
                                    Semua {role.label}
                                </option>
                            ))}
                        </select>
                    )}
                    {recipientType === 'unit' && (
                        <>
                            <select name="recipient_unit_id" defaultValue="" className={inputClass} aria-label="Unit">
                                <option value="" disabled>
                                    Pilih unit
                                </option>
                                {recipients.units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>
                                        {unit.name}
                                    </option>
                                ))}
                            </select>
                            <p className="text-xs text-gray-600">PIC yang ditambahkan ke unit ini belakangan ikut mendapat akses sampai tanggal kedaluwarsa.</p>
                        </>
                    )}
                    {recipientType === 'peran' && (
                        <p className="text-xs text-gray-600">Pemegang peran ini yang ditambahkan belakangan ikut mendapat akses sampai tanggal kedaluwarsa.</p>
                    )}
                    {(errors.recipient_type || errors.recipient_user_id || errors.recipient_role || errors.recipient_unit_id) && (
                        <p className="text-sm text-red-600">{errors.recipient_type || errors.recipient_user_id || errors.recipient_role || errors.recipient_unit_id}</p>
                    )}

                    <label className="block text-sm">
                        Hak
                        <select name="permission" defaultValue="baca" className={`mt-1 ${inputClass}`}>
                            <option value="baca">Baca</option>
                            {!isOutsideSpi && <option value="unggah">Unggah</option>}
                            {!isOutsideSpi && <option value="kelola">Kelola</option>}
                        </select>
                    </label>
                    {errors.permission && <p className="text-sm text-red-600">{errors.permission}</p>}

                    {recipientType === 'pengguna' && selectedUser?.is_guest_reviewer && (
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="allow_download" value="1" />
                            Izinkan unduh
                        </label>
                    )}

                    <label className="block text-sm">
                        Berlaku sampai (wajib)
                        <input type="date" name="expires_on" min={sharing.today} className={`mt-1 ${inputClass}`} />
                    </label>
                    {errors.expires_on && <p className="text-sm text-red-600">{errors.expires_on}</p>}

                    {isOutsideSpi && (
                        <p className="text-xs text-gray-600">
                            Penerima di luar tim SPI hanya membaca di browser tanpa unduh atau cetak.
                            {sharing.needs_approval_outside_spi && ' Karena berlabel Rahasia, akses aktif setelah disetujui Dewan Pengawas.'}
                        </p>
                    )}

                    <button type="submit" disabled={processing} className={primaryButton}>
                        Bagikan
                    </button>
                </>
            )}
        </Form>
    );
}

/**
 * Panel Bagikan untuk folder (H-05) dan berkas (H-06), US-19: daftar share yang masih berjalan dan formulir berbagi.
 */
export default function SharePanel({ sharing }) {
    const [isOpen, setIsOpen] = useState(false);

    if (!sharing) {
        return null;
    }

    return (
        <section className="rounded-lg border bg-white p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-semibold">Dibagikan</h2>
                <button type="button" onClick={() => setIsOpen((current) => !current)} className="text-sm font-medium text-gray-700 underline">
                    {isOpen ? 'Tutup' : 'Bagikan'}
                </button>
            </div>

            {sharing.shares.length === 0 ? (
                <p className="mt-2 text-sm text-gray-500">Belum dibagikan.</p>
            ) : (
                <ul className="mt-2 divide-y text-sm">
                    {sharing.shares.map((share) => (
                        <li key={share.id} className="py-2">
                            <p className="font-medium">{share.recipient}</p>
                            <p className="text-xs text-gray-600">
                                {share.permission_label}
                                {share.allow_download && ' · boleh unduh'} · sampai {share.expires_on} · {share.status_label} · oleh {share.shared_by}
                            </p>
                            {share.can_revoke && (
                                <Form action={`/bagikan/${share.id}`} method="delete">
                                    {({ processing }) => (
                                        <button type="submit" disabled={processing} className="mt-1 text-xs font-medium text-red-700 underline">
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
