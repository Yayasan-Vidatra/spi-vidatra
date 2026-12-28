import { Head, useForm } from '@inertiajs/react';
import { formatDate } from '../../components/fileFormat';
import { FormFooter } from '../../components/FormSection';
import PageHeader from '../../components/PageHeader';
import { contentSummary, initialContent, toPayload } from '../../components/requestContent';
import RequestContentFields from '../../components/RequestContentFields';
import AppLayout from '../../layouts/AppLayout';

/**
 * Menambah unit, bidang, atau dokumen ke permintaan yang berjalan (US-46). Yang sudah ada tidak berubah.
 */
export default function Tambah({ batch, rooms, units, formatGroups, maxItems }) {
    const roomDivisions = Object.fromEntries(rooms.map((room) => [room.unit_id, room.divisions]));
    const { data, setData, transform, post, processing, errors } = useForm({ content: initialContent(units, { rooms: roomDivisions }) });

    const submit = (event) => {
        event.preventDefault();
        transform(({ content }) => toPayload(content, units, roomDivisions));
        post(`/permintaan-dokumen/${batch.id}/tambah`, { preserveScroll: 'errors' });
    };

    return (
        <AppLayout rapat>
            <Head title={`Tambah isi · ${batch.name}`} />
            <PageHeader
                breadcrumb={[
                    { label: 'Permintaan Dokumen', href: '/permintaan-dokumen' },
                    { label: batch.name, href: `/permintaan-dokumen/${batch.id}` },
                    { label: 'Tambah isi' },
                ]}
                title="Tambah unit, bidang, atau dokumen"
                description={`Pilih unit yang mendapat tambahan. Isi yang sudah ada tidak berubah, dan tenggatnya tetap ${formatDate(batch.due_date)}.`}
            />

            <form onSubmit={submit} className="flex max-w-[820px] flex-col gap-8">
                <RequestContentFields
                    units={units}
                    rooms={roomDivisions}
                    formatGroups={formatGroups}
                    maxItems={maxItems}
                    content={data.content}
                    onChange={(changes) => setData((current) => ({ content: { ...current.content, ...changes } }))}
                    errors={errors}
                />
                <FormFooter submitLabel="Simpan tambahan" cancelHref={`/permintaan-dokumen/${batch.id}`} processing={processing} summary={contentSummary(data.content)} />
            </form>
        </AppLayout>
    );
}
