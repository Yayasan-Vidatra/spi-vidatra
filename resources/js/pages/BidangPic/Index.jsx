import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { RowMenu } from '../../components/ActionMenu';
import Alert from '../../components/Alert';
import { Person } from '../../components/Avatar';
import Badge from '../../components/Badge';
import Button from '../../components/Button';
import Card from '../../components/Card';
import EmptyState from '../../components/EmptyState';
import Field, { Input, Select } from '../../components/Field';
import Ikon from '../../components/Ikon';
import Modal from '../../components/Modal';
import PageHeader from '../../components/PageHeader';
import { UnitBadge } from '../../components/Penanda';
import AppLayout from '../../layouts/AppLayout';

/**
 * Formulir di dalam dialog: isi, galat umum, lalu tombol kirim dan Batal. Dialog tertutup setelah berhasil.
 */
function DialogForm({ action, method, submitLabel, danger = false, onClose, children }) {
    return (
        <Form action={action} method={method} className="flex flex-col gap-4" options={{ preserveScroll: true }} onSuccess={onClose}>
            {({ errors, processing }) => (
                <>
                    {typeof children === 'function' ? children(errors) : children}
                    {(errors.division || errors.is_active) && <Alert>{errors.division || errors.is_active}</Alert>}
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" variant={danger ? 'danger-outline' : 'primary'} disabled={processing}>
                            {submitLabel}
                        </Button>
                        <Button variant="secondary" onClick={onClose}>
                            Batal
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

function DialogContent({ type, unit, division, holder, onClose }) {
    if (type === 'tambah-bidang') {
        return (
            <DialogForm action="/bidang-pic" method="post" submitLabel="Tambah bidang" onClose={onClose}>
                {(errors) => (
                    <>
                        <input type="hidden" name="unit_id" value={unit.id} />
                        <Field label="Nama bidang" hint={`Hanya berlaku di ${unit.name}.`} error={errors.name || errors.unit_id}>
                            <Input name="name" maxLength={100} placeholder="Perpustakaan" />
                        </Field>
                    </>
                )}
            </DialogForm>
        );
    }

    const url = `/bidang-pic/${division.id}`;

    if (type === 'tambah-pemegang') {
        const holderIds = division.holders.map((holder) => holder.id);

        return (
            <DialogForm action={`${url}/pemegang`} method="post" submitLabel="Tambah pemegang" onClose={onClose}>
                {(errors) => (
                    <Field label="PIC" hint={`Hanya PIC aktif dari ${unit.name}.`} error={errors.user_id}>
                        <Select name="user_id" defaultValue="">
                            <option value="" disabled>
                                Pilih PIC
                            </option>
                            {unit.pics
                                .filter((pic) => !holderIds.includes(pic.id))
                                .map((pic) => (
                                    <option key={pic.id} value={pic.id}>
                                        {pic.name} ({pic.email})
                                    </option>
                                ))}
                        </Select>
                    </Field>
                )}
            </DialogForm>
        );
    }

    if (type === 'ganti-nama') {
        return (
            <DialogForm action={url} method="patch" submitLabel="Simpan nama" onClose={onClose}>
                {(errors) => (
                    <Field label="Nama bidang" error={errors.name}>
                        <Input name="name" maxLength={100} defaultValue={division.name} />
                    </Field>
                )}
            </DialogForm>
        );
    }

    if (type === 'nonaktifkan') {
        return (
            <DialogForm action={url} method="patch" submitLabel="Ya, nonaktifkan" danger onClose={onClose}>
                <input type="hidden" name="is_active" value="0" />
                <p className="text-isi leading-normal text-teks-2">
                    {division.holders.length === 0
                        ? 'Bidang ini tidak punya pemegang.'
                        : `Bidang ini masih punya ${division.holders.length} pemegang: ${division.holders.map((holder) => holder.name).join(', ')}. Mereka tetap tersimpan sebagai pemegang.`}{' '}
                    Bidang nonaktif tidak bisa dipilih untuk permintaan baru, dan bisa diaktifkan lagi kapan saja.
                </p>
            </DialogForm>
        );
    }

    if (type === 'lepas') {
        const isLastHead = division.is_head && division.holders.length === 1;
        const activeDivisions = unit.divisions.filter((item) => item.is_active && item.holders.some((person) => person.id === holder.id));
        const isLastActiveDivision = division.is_active && activeDivisions.length === 1;

        return (
            <DialogForm action={`${url}/pemegang/${holder.id}`} method="delete" submitLabel="Ya, lepas" danger onClose={onClose}>
                <p className="text-isi leading-normal break-words text-teks-2">
                    {holder.name} tidak lagi memegang bidang {division.name} di {unit.name}.
                </p>
                {isLastHead && <Alert tone="peringatan">{unit.name} tidak akan punya kepala unit.</Alert>}
                {isLastActiveDivision && <Alert tone="peringatan">{holder.name} tidak akan punya bidang aktif.</Alert>}
            </DialogForm>
        );
    }

    return (
        <DialogForm action={url} method="delete" submitLabel="Ya, hapus" danger onClose={onClose}>
            <p className="text-isi leading-normal text-teks-2">Bidang {division.name} dihapus dari {unit.name}. Tindakan ini tidak bisa dibatalkan.</p>
        </DialogForm>
    );
}

const dialogTitles = {
    'tambah-bidang': (unit) => `Tambah bidang di ${unit.name}`,
    'tambah-pemegang': (unit, division) => `Tambah pemegang ${division.name}`,
    'ganti-nama': (unit, division) => `Ganti nama ${division.name}`,
    nonaktifkan: (unit, division) => `Nonaktifkan ${division.name}`,
    hapus: (unit, division) => `Hapus ${division.name}`,
    lepas: (unit, division, holder) => `Lepas ${holder.name}`,
};

function DivisionRow({ unit, division, onOpen }) {
    const hasCandidates = unit.pics.length > division.holders.length;
    const setActive = (isActive) => router.patch(`/bidang-pic/${division.id}`, { is_active: isActive }, { preserveScroll: true });

    return (
        <li className="flex flex-col gap-3 px-5 py-4 max-md:px-4">
            <div className="flex items-center gap-2">
                <div className="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                    <h3 className={`text-isi-besar font-bold break-words ${division.is_active ? '' : 'text-teks-3'}`}>{division.name}</h3>
                    {division.is_head && <Badge tone="aksen">Kepala unit</Badge>}
                    {!division.is_active && <Badge>Nonaktif</Badge>}
                </div>
                {division.is_active && hasCandidates && (
                    <Button size="sm" variant="tint" aria-label={`Tambah pemegang ${division.name}`} onClick={() => onOpen('tambah-pemegang', unit, division)}>
                        <Ikon name="tambah" />
                        Pemegang
                    </Button>
                )}
                <RowMenu
                    name={division.name}
                    actions={[
                        { label: 'Ganti nama', onClick: () => onOpen('ganti-nama', unit, division) },
                        !division.is_head && division.is_active && { label: 'Nonaktifkan', onClick: () => onOpen('nonaktifkan', unit, division) },
                        !division.is_active && { label: 'Aktifkan', icon: 'centang', onClick: () => setActive(true) },
                        !division.is_head && division.holders.length === 0 && { label: 'Hapus', icon: 'sampah', danger: true, onClick: () => onOpen('hapus', unit, division) },
                    ]}
                />
            </div>

            {division.holders.length === 0 ? (
                <p className="text-isi text-teks-3">Belum ada pemegang.</p>
            ) : (
                <ul className="flex flex-col gap-2.5">
                    {division.holders.map((holder) => (
                        <li key={holder.id} className="flex items-center justify-between gap-3">
                            <Person name={holder.name} detail={holder.email} />
                            <Button size="sm" variant="ghost" className="px-3 text-bahaya" aria-label={`Lepas ${holder.name} dari ${division.name}`} onClick={() => onOpen('lepas', unit, division, holder)}>
                                Lepas
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </li>
    );
}

function UnitWarnings({ unit }) {
    const picsWithoutDivision = unit.pics.filter((pic) => !pic.has_active_division);

    if (unit.has_head && picsWithoutDivision.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2 px-5 pb-4 max-md:px-4">
            {!unit.has_head && (
                <Alert tone="peringatan">
                    Belum ada kepala unit.{' '}
                    {unit.pics.length === 0 ? 'Unit ini belum punya PIC aktif; minta Super Admin menambahkannya.' : 'Pilih pemegang untuk bidang bertanda Kepala unit.'}
                </Alert>
            )}
            {picsWithoutDivision.length > 0 && (
                <Alert tone="peringatan">PIC tanpa bidang aktif: {picsWithoutDivision.map((pic) => pic.name).join(', ')}. Tambahkan sebagai pemegang salah satu bidang.</Alert>
            )}
        </div>
    );
}

/**
 * H-18 Bidang PIC (US-35, US-36) untuk Kepala SPI: satu kartu per unit berisi bidang dan pemegangnya. Kepala unit
 * mewakili semua bidang di unitnya.
 */
export default function Index({ units }) {
    const [dialog, setDialog] = useState(null);
    const open = (type, unit, division = null, holder = null) => setDialog({ type, unit, division, holder });
    const close = () => setDialog(null);

    return (
        <AppLayout>
            <Head title="Bidang PIC" />
            <PageHeader
                title="Bidang PIC"
                description="Siapa yang mengurus dokumen di setiap unit. Satu PIC bisa memegang beberapa bidang, dan kepala unit mewakili semua bidang di unitnya."
            />

            {units.length === 0 && <EmptyState description="Belum ada unit." />}

            <div className="grid items-start gap-5 xl:grid-cols-2">
                {units.map((unit) => (
                    <Card key={unit.id}>
                        <div className="flex flex-wrap items-center gap-3 px-5 py-4 max-md:px-4">
                            <UnitBadge unit={unit.name} besar hias />
                            <h2 className="min-w-0 flex-1 text-judul font-bold break-words">{unit.name}</h2>
                            <Button size="sm" variant="secondary" aria-label={`Tambah bidang di ${unit.name}`} onClick={() => open('tambah-bidang', unit)}>
                                Tambah bidang
                            </Button>
                        </div>
                        <UnitWarnings unit={unit} />
                        <ul className="divide-y divide-garis-dalam border-t border-garis-dalam">
                            {unit.divisions.map((division) => (
                                <DivisionRow key={division.id} unit={unit} division={division} onOpen={open} />
                            ))}
                        </ul>
                    </Card>
                ))}
            </div>

            <Modal open={dialog !== null} onClose={close} title={dialog ? dialogTitles[dialog.type](dialog.unit, dialog.division, dialog.holder) : ''}>
                {dialog && <DialogContent {...dialog} onClose={close} />}
            </Modal>
        </AppLayout>
    );
}
