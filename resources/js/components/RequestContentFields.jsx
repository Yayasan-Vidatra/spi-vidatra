import { useRef } from 'react';
import Alert from './Alert';
import Button from './Button';
import Field, { Checkbox, Input, Select, Textarea } from './Field';
import { FormSection } from './FormSection';
import Ikon from './Ikon';
import { UnitBadge } from './Penanda';
import { availableDivisions, divisionNames, emptyItem, unmatchedDivisions } from './requestContent';

/**
 * Galat untuk kolom daftar: kolomnya sendiri atau salah satu isinya, misalnya items.0.formats.1.
 */
function listError(errors, prefix) {
    return errors[prefix] ?? Object.entries(errors).find(([key]) => key.startsWith(`${prefix}.`))?.[1];
}

const toggled = (list, value, isOn) => (isOn ? [...list.filter((entry) => entry !== value), value] : list.filter((entry) => entry !== value));

function UnitFields({ unit, content, rooms, onChange, errors, errorIndex }) {
    const isSelected = content.unitIds.includes(unit.id);
    const existing = rooms[unit.id];
    const newDivisions = unit.divisions.filter((division) => !existing?.some((other) => other.id === division.id));
    const unmatched = isSelected ? unmatchedDivisions(content, unit, rooms) : [];
    const error = (key) => (errorIndex >= 0 ? listError(errors, `units.${errorIndex}.${key}`) : undefined);

    return (
        <li className="flex flex-col gap-3 px-4 py-3.5 max-md:px-3">
            <Checkbox
                className="font-medium"
                checked={isSelected}
                onChange={(event) => onChange({ unitIds: toggled(content.unitIds, unit.id, event.target.checked) })}
                label={
                    <>
                        <UnitBadge unit={unit.name} hias /> <span className="pl-1">{unit.name}</span>
                        {existing && <span className="font-normal text-teks-3"> · sudah ada di permintaan ini</span>}
                    </>
                }
            />
            {isSelected && (
                <div className="flex flex-col gap-3 pl-[26px]">
                    {unit.pic_count === 0 && (
                        <Alert tone="peringatan">Unit ini belum punya PIC aktif, jadi belum ada yang diberi tahu. Permintaan tetap bisa disimpan.</Alert>
                    )}
                    <fieldset className="flex min-w-0 flex-col gap-2">
                        <legend className="mb-1.5 text-ket text-teks-3">{existing ? 'Tambah bidang' : 'Bidang'}</legend>
                        {existing && <p className="text-ket text-teks-3">Sudah diminta: {existing.map((division) => division.name).join(', ')}.</p>}
                        <div className="flex flex-wrap gap-x-5 gap-y-2">
                            {newDivisions.map((division) => (
                                <Checkbox
                                    key={division.id}
                                    label={division.name}
                                    checked={content.divisionIds[unit.id].includes(division.id)}
                                    onChange={(event) =>
                                        onChange({ divisionIds: { ...content.divisionIds, [unit.id]: toggled(content.divisionIds[unit.id], division.id, event.target.checked) } })
                                    }
                                />
                            ))}
                            {newDivisions.length === 0 && <span className="text-isi text-teks-3">Semua bidang aktif sudah diminta.</span>}
                        </div>
                    </fieldset>
                    {error('division_ids') && <Alert>{error('division_ids')}</Alert>}
                    {unmatched.map((name) => (
                        <Field key={name} label={`Dokumen bidang ${name} masuk ke bidang apa di ${unit.name}?`}>
                            <Select
                                value={content.mappings[unit.id]?.[name] ?? ''}
                                onChange={(event) =>
                                    onChange({ mappings: { ...content.mappings, [unit.id]: { ...content.mappings[unit.id], [name]: event.target.value } } })
                                }
                            >
                                <option value="">Pilih bidang</option>
                                {availableDivisions(content, unit, rooms).map((division) => (
                                    <option key={division.id} value={division.id}>
                                        {division.name}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                    ))}
                    {error('mappings') && <Alert>{error('mappings')}</Alert>}
                </div>
            )}
        </li>
    );
}

function ItemFields({ index, item, names, formatGroups, onChange, onRemove, errors }) {
    const error = (key) => listError(errors, `items.${index}.${key}`);

    return (
        <fieldset className="flex min-w-0 flex-col gap-4 rounded-kartu border border-garis p-5 max-md:p-4">
            <legend className="sr-only">Dokumen {index + 1}</legend>
            <div className="flex items-center justify-between gap-3">
                <span aria-hidden="true" className="text-isi-besar font-bold">
                    Dokumen {index + 1}
                </span>
                <button type="button" onClick={onRemove} aria-label={`Hapus dokumen ${index + 1}`} className="min-h-8 cursor-pointer text-isi font-medium text-bahaya hover:underline">
                    Hapus
                </button>
            </div>
            <div className="grid gap-4 md:grid-cols-[1fr_200px]">
                <Field label="Nama dokumen" error={error('name')}>
                    <Input value={item.name} maxLength={150} placeholder="Laporan kas Oktober" onChange={(event) => onChange({ name: event.target.value })} />
                </Field>
                <Field label="Bidang" error={error('division')}>
                    <Select value={item.division} onChange={(event) => onChange({ division: event.target.value })}>
                        <option value="">Pilih bidang</option>
                        {/* Bidang yang tadinya dipilih lalu tidak dicentang lagi tetap terlihat agar bisa dipetakan atau diganti. */}
                        {item.division && !names.includes(item.division) && <option value={item.division}>{item.division}</option>}
                        {names.map((name) => (
                            <option key={name} value={name}>
                                {name}
                            </option>
                        ))}
                    </Select>
                </Field>
            </div>
            <Field label="Keterangan (opsional)" error={error('description')}>
                <Textarea value={item.description} maxLength={1000} rows={2} onChange={(event) => onChange({ description: event.target.value })} />
            </Field>
            <Field as="div" label="Format yang diterima" error={error('formats')}>
                <div className="flex flex-wrap gap-x-5 gap-y-2 font-normal">
                    {formatGroups.map((group) => (
                        <Checkbox
                            key={group.key}
                            checked={item.formats.includes(group.key)}
                            onChange={(event) => onChange({ formats: toggled(item.formats, group.key, event.target.checked) })}
                            label={
                                <>
                                    {group.label} <span className="text-ket text-teks-3">({group.extensions.map((extension) => `.${extension}`).join(', ')})</span>
                                </>
                            }
                        />
                    ))}
                </div>
            </Field>
        </fieldset>
    );
}

/**
 * Unit, bidang per unit, dan daftar dokumen untuk H-16 dan tambahan isi permintaan (US-38, US-46). `rooms` berisi bidang
 * yang sudah ada per unit pada permintaan yang berjalan.
 */
export default function RequestContentFields({ firstNumber = 1, units, rooms = {}, formatGroups, maxItems, content, onChange, errors }) {
    const nextKey = useRef(content.items.length);
    const names = divisionNames(content, units, rooms);
    const isAllSelected = content.unitIds.length === units.length;
    const orderedIds = units.filter((unit) => content.unitIds.includes(unit.id)).map((unit) => unit.id);
    const changeItem = (key, changes) => onChange({ items: content.items.map((item) => (item.key === key ? { ...item, ...changes } : item)) });

    return (
        <>
            <FormSection number={firstNumber} title="Unit dan bidang" description="Setiap unit hanya melihat ruangnya sendiri.">
                <fieldset className="flex min-w-0 flex-col gap-2">
                    <legend className="sr-only">Unit dan bidang</legend>
                    <ul className="divide-y divide-garis-dalam rounded-kartu border border-garis">
                        <li className="px-4 py-3 max-md:px-3">
                            <Checkbox label="Pilih semua" checked={isAllSelected} onChange={(event) => onChange({ unitIds: event.target.checked ? units.map((unit) => unit.id) : [] })} />
                        </li>
                        {units.map((unit) => (
                            <UnitFields key={unit.id} unit={unit} content={content} rooms={rooms} onChange={onChange} errors={errors} errorIndex={orderedIds.indexOf(unit.id)} />
                        ))}
                    </ul>
                    {errors.units && <Alert>{errors.units}</Alert>}
                </fieldset>
            </FormSection>

            <FormSection
                number={firstNumber + 1}
                title="Daftar dokumen (opsional)"
                description="Setiap dokumen diminta dari semua unit yang dipilih. Tanpa daftar, unit mengunggah berkas langsung ke folder bidangnya."
            >
                {content.items.map((item, index) => (
                    <ItemFields
                        key={item.key}
                        index={index}
                        item={item}
                        names={names}
                        formatGroups={formatGroups}
                        errors={errors}
                        onChange={(changes) => changeItem(item.key, changes)}
                        onRemove={() => onChange({ items: content.items.filter((entry) => entry.key !== item.key) })}
                    />
                ))}
                {errors.items && <Alert>{errors.items}</Alert>}
                {content.items.length < maxItems && (
                    <Button variant="tint" className="self-start" onClick={() => onChange({ items: [...content.items, emptyItem(nextKey.current++)] })}>
                        <Ikon name="tambah" />
                        Tambah dokumen
                    </Button>
                )}
            </FormSection>
        </>
    );
}
