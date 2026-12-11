import { Form, Head } from '@inertiajs/react';
import Button from '../../components/Button';
import Card from '../../components/Card';
import Field, { Input, Select } from '../../components/Field';
import PageHeader from '../../components/PageHeader';
import AppLayout from '../../layouts/AppLayout';

export default function Buat({ units, auditors, today }) {
    return (
        <AppLayout rapat>
            <Head title="Buat penugasan" />
            <PageHeader
                breadcrumb={[{ label: 'Penugasan', href: '/penugasan' }, { label: 'Buat penugasan' }]}
                title="Buat penugasan"
                description="Kode dibuat otomatis dengan format tahun-nomor urut-unit-topik, dan tujuh subfolder baku langsung terbentuk."
            />

            <Card padded className="max-w-[720px]">
                <Form action="/penugasan" method="post" className="flex flex-col gap-5">
                    {({ errors, processing }) => (
                        <>
                            <Field label="Unit yang diaudit" error={errors.unit_id}>
                                <Select name="unit_id" defaultValue="">
                                    <option value="" disabled>
                                        Pilih unit
                                    </option>
                                    {units.map((unit) => (
                                        <option key={unit.id} value={unit.id}>
                                            {unit.code} · {unit.name}
                                        </option>
                                    ))}
                                </Select>
                            </Field>

                            <Field label="Topik singkat" error={errors.title}>
                                <Input name="title" maxLength={100} placeholder="Audit Keuangan Semester 1" />
                            </Field>

                            <div className="grid gap-5 md:grid-cols-2">
                                <Field label="Tanggal mulai" hint="Menentukan tahun dan nomor urut." error={errors.start_date}>
                                    <Input name="start_date" type="date" defaultValue={today} />
                                </Field>
                                <Field label="Tanggal selesai (opsional)" error={errors.end_date}>
                                    <Input name="end_date" type="date" />
                                </Field>
                            </div>

                            <Field label="Ketua tim (opsional)" hint="Ketua tim otomatis ditunjuk sebagai auditor penugasan." error={errors.team_lead_id}>
                                <Select name="team_lead_id" defaultValue="">
                                    <option value="">Belum ditentukan</option>
                                    {auditors.map((auditor) => (
                                        <option key={auditor.id} value={auditor.id}>
                                            {auditor.name} ({auditor.email})
                                        </option>
                                    ))}
                                </Select>
                            </Field>

                            <Button type="submit" full className="self-start" disabled={processing}>
                                Buat penugasan
                            </Button>
                        </>
                    )}
                </Form>
            </Card>
        </AppLayout>
    );
}
