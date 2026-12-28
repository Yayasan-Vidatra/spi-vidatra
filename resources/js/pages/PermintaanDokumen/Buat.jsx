import { Head, useForm } from '@inertiajs/react';
import DueDateWarning from '../../components/DueDateWarning';
import Field, { Input, Select, Textarea } from '../../components/Field';
import { FormFooter, FormSection } from '../../components/FormSection';
import PageHeader from '../../components/PageHeader';
import { contentSummary, initialContent, toPayload } from '../../components/requestContent';
import RequestContentFields from '../../components/RequestContentFields';
import AppLayout from '../../layouts/AppLayout';

/**
 * H-16 Buat Permintaan (US-38): satu halaman untuk nama, tenggat, unit dan bidang, daftar dokumen, dan penugasan terkait.
 */
export default function Buat({ units, assignments, defaultAssignmentId, defaultUnitId, formatGroups, maxItems, today, holidays }) {
    const { data, setData, transform, post, processing, errors } = useForm({
        name: '',
        description: '',
        due_date: '',
        assignment_id: defaultAssignmentId ?? '',
        content: initialContent(units, { selectedUnitIds: defaultUnitId ? [defaultUnitId] : [] }),
    });

    const submit = (event) => {
        event.preventDefault();
        transform(({ content, ...details }) => ({ ...details, ...toPayload(content, units) }));
        post('/permintaan-dokumen', { preserveScroll: 'errors' });
    };

    return (
        <AppLayout rapat>
            <Head title="Buat permintaan dokumen" />
            <PageHeader
                breadcrumb={[{ label: 'Permintaan Dokumen', href: '/permintaan-dokumen' }, { label: 'Buat permintaan' }]}
                title="Buat permintaan dokumen"
                description="Setiap unit mendapat ruangnya sendiri dengan satu folder per bidang. Pemegang bidang dan kepala unit diberi tahu."
            />

            <form onSubmit={submit} className="flex max-w-[820px] flex-col gap-8">
                <FormSection number={1} title="Permintaannya">
                    <Field label="Nama permintaan" error={errors.name}>
                        <Input value={data.name} maxLength={150} placeholder="Laporan keuangan semester 1" onChange={(event) => setData('name', event.target.value)} />
                    </Field>
                    <div className="grid gap-5 md:grid-cols-2">
                        <Field label="Tenggat" hint="Berlaku sampai pukul 23.59 WITA." error={errors.due_date}>
                            <Input type="date" min={today} value={data.due_date} onChange={(event) => setData('due_date', event.target.value)} />
                            <DueDateWarning date={data.due_date} holidays={holidays} />
                        </Field>
                        <Field label="Penugasan terkait (opsional)" hint="Dokumen yang diterima masuk ke 04 Bukti Unit." error={errors.assignment_id}>
                            <Select value={data.assignment_id} onChange={(event) => setData('assignment_id', event.target.value)}>
                                <option value="">Tidak terkait penugasan</option>
                                {assignments.map((assignment) => (
                                    <option key={assignment.id} value={assignment.id}>
                                        {assignment.code}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                    </div>
                    <Field label="Keterangan (opsional)" error={errors.description}>
                        <Textarea value={data.description} rows={2} maxLength={1000} onChange={(event) => setData('description', event.target.value)} />
                    </Field>
                </FormSection>

                <RequestContentFields
                    firstNumber={2}
                    units={units}
                    formatGroups={formatGroups}
                    maxItems={maxItems}
                    content={data.content}
                    onChange={(changes) => setData((current) => ({ ...current, content: { ...current.content, ...changes } }))}
                    errors={errors}
                />

                <FormFooter submitLabel="Buat permintaan" cancelHref="/permintaan-dokumen" processing={processing} summary={contentSummary(data.content)} />
            </form>
        </AppLayout>
    );
}
