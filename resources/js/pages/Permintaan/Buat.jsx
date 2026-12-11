import { Form, Head } from '@inertiajs/react';
import { useRef, useState } from 'react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Card from '../../components/Card';
import DueDateWarning from '../../components/DueDateWarning';
import Field, { Input, Select, Textarea } from '../../components/Field';
import PageHeader from '../../components/PageHeader';
import AppLayout from '../../layouts/AppLayout';

/**
 * Error for a list field: the field itself or any of its entries, e.g. items.0.formats.1.
 */
function listError(errors, prefix) {
    return errors[prefix] ?? Object.entries(errors).find(([key]) => key.startsWith(`${prefix}.`))?.[1];
}

function ItemFields({ index, formatGroups, selectedFormats, onToggleFormat, errors, canRemove, onRemove }) {
    const prefix = `items[${index}]`;

    return (
        <fieldset className="flex min-w-0 flex-col gap-4 rounded-kontrol border border-garis p-4 max-md:p-3">
            <div className="flex items-center justify-between gap-3">
                <legend className="text-isi font-semibold">Dokumen {index + 1}</legend>
                {canRemove && (
                    <button type="button" onClick={onRemove} className="min-h-8 cursor-pointer text-isi font-medium text-bahaya hover:underline">
                        Hapus
                    </button>
                )}
            </div>

            <Field label="Nama dokumen" error={errors[`items.${index}.name`]}>
                <Input name={`${prefix}[name]`} maxLength={150} placeholder="Laporan kas Oktober" />
            </Field>

            <Field label="Keterangan (opsional)" error={errors[`items.${index}.description`]}>
                <Textarea name={`${prefix}[description]`} maxLength={1000} rows={2} />
            </Field>

            <Field as="div" label="Format yang diterima" error={listError(errors, `items.${index}.formats`)}>
                <div className="flex flex-wrap gap-x-5 gap-y-2 font-normal">
                    {formatGroups.map((group) => (
                        <label key={group.key} className="flex min-h-8 items-center gap-2 text-isi">
                            <input
                                type="checkbox"
                                className="size-4 accent-aksen"
                                name={`${prefix}[formats][]`}
                                value={group.key}
                                checked={selectedFormats.includes(group.key)}
                                onChange={(event) => onToggleFormat(group.key, event.target.checked)}
                            />
                            {group.label}
                            <span className="text-ket text-teks-3">({group.extensions.map((extension) => `.${extension}`).join(', ')})</span>
                        </label>
                    ))}
                </div>
            </Field>
        </fieldset>
    );
}

/**
 * H-07 Buat Permintaan (US-15): unit tujuan, tenggat, dan daftar dokumen dengan format yang diterima.
 */
export default function Buat({ assignment, units, defaultUnitId, formatGroups, maxItems, today, holidays }) {
    const nextRowId = useRef(1);
    const [dueDate, setDueDate] = useState('');
    const [rows, setRows] = useState([{ id: 0, formats: [] }]);

    const addRow = () => {
        setRows((current) => [...current, { id: nextRowId.current++, formats: [] }]);
    };

    const removeRow = (rowId) => {
        setRows((current) => current.filter((row) => row.id !== rowId));
    };

    // Each format is kept at most once per row, however often its checkbox fires.
    const toggleFormat = (rowId, formatKey, isChecked) => {
        setRows((current) =>
            current.map((row) => {
                if (row.id !== rowId) {
                    return row;
                }

                const others = row.formats.filter((key) => key !== formatKey);

                return { ...row, formats: isChecked ? [...others, formatKey] : others };
            }),
        );
    };

    return (
        <AppLayout rapat>
            <Head title={`Buat permintaan · ${assignment.code}`} />
            <PageHeader
                breadcrumb={[
                    { label: 'Penugasan', href: '/penugasan' },
                    { label: assignment.code, href: `/penugasan/${assignment.id}` },
                    { label: 'Permintaan dokumen', href: `/penugasan/${assignment.id}/permintaan` },
                    { label: 'Buat permintaan dokumen' },
                ]}
                title="Buat permintaan dokumen"
                description="Setiap dokumen menjadi slot unggah di folder 02 Permintaan Dokumen. Semua PIC unit tujuan diberi tahu."
            />

            <Card padded className="max-w-[720px]">
                <Form action={`/penugasan/${assignment.id}/permintaan`} method="post" className="flex flex-col gap-5">
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-5 md:grid-cols-2">
                                <Field label="Unit tujuan" error={errors.unit_id}>
                                    <Select name="unit_id" defaultValue={defaultUnitId}>
                                        {units.map((unit) => (
                                            <option key={unit.id} value={unit.id}>
                                                {unit.code} · {unit.name}
                                                {unit.pic_count === 0 ? ' (belum ada PIC)' : ''}
                                            </option>
                                        ))}
                                    </Select>
                                </Field>
                                <Field label="Tenggat" hint="Berlaku sampai pukul 23.59 WITA." error={errors.due_date}>
                                    <Input name="due_date" type="date" min={today} onChange={(event) => setDueDate(event.target.value)} />
                                    <DueDateWarning date={dueDate} holidays={holidays} />
                                </Field>
                            </div>

                            <div className="flex flex-col gap-3">
                                <p className="text-isi font-medium">Dokumen yang diminta</p>
                                {rows.map((row, index) => (
                                    <ItemFields
                                        key={row.id}
                                        index={index}
                                        formatGroups={formatGroups}
                                        selectedFormats={row.formats}
                                        onToggleFormat={(formatKey, isChecked) => toggleFormat(row.id, formatKey, isChecked)}
                                        errors={errors}
                                        canRemove={rows.length > 1}
                                        onRemove={() => removeRow(row.id)}
                                    />
                                ))}
                                {errors.items && <Alert>{errors.items}</Alert>}
                                {rows.length < maxItems && (
                                    <Button size="sm" variant="secondary" className="self-start" onClick={addRow}>
                                        Tambah dokumen
                                    </Button>
                                )}
                            </div>

                            <Button type="submit" full className="self-start" disabled={processing}>
                                Buat permintaan
                            </Button>
                        </>
                    )}
                </Form>
            </Card>
        </AppLayout>
    );
}
