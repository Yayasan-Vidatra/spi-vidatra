import { Form, Head, Link } from '@inertiajs/react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Card from '../../components/Card';
import ClassificationBadge from '../../components/ClassificationBadge';
import DataTable, { CardRow } from '../../components/DataTable';
import EmptyState from '../../components/EmptyState';
import Field, { Input, Select } from '../../components/Field';
import PageHeader from '../../components/PageHeader';
import Pagination from '../../components/Pagination';
import ScanStatusBadge from '../../components/ScanStatusBadge';
import AppLayout from '../../layouts/AppLayout';

function Filters({ filters, options }) {
    return (
        <Form action="/cari" method="get" className="grid grid-cols-[repeat(auto-fit,minmax(180px,1fr))] items-end gap-3 border-b border-garis-dalam px-6 py-4 max-md:p-4">
            {({ errors, processing }) => (
                <>
                    <Field kecil label="Nama berkas" className="col-span-full">
                        <Input type="search" name="q" defaultValue={filters.q ?? ''} maxLength={100} />
                    </Field>
                    <Field kecil label="Label">
                        <Select name="classification" defaultValue={filters.classification ?? ''}>
                            <option value="">Semua label</option>
                            {options.classifications.map((classification) => (
                                <option key={classification.value} value={classification.value}>
                                    {classification.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field kecil label="Unit">
                        <Select name="unit_id" defaultValue={filters.unit_id ?? ''}>
                            <option value="">Semua unit</option>
                            {options.units.map((unit) => (
                                <option key={unit.id} value={unit.id}>
                                    {unit.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field kecil label="Tahun">
                        <Select name="year" defaultValue={filters.year ?? ''}>
                            <option value="">Semua tahun</option>
                            {options.years.map((year) => (
                                <option key={year} value={year}>
                                    {year}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field kecil label="Penugasan">
                        <Select name="assignment_id" defaultValue={filters.assignment_id ?? ''}>
                            <option value="">Semua penugasan</option>
                            {options.assignments.map((assignment) => (
                                <option key={assignment.id} value={assignment.id}>
                                    {assignment.code}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Button type="submit" variant="aksen-outline" disabled={processing}>
                        Cari
                    </Button>
                    {Object.values(errors).length > 0 && <Alert className="col-span-full">{Object.values(errors)[0]}</Alert>}
                </>
            )}
        </Form>
    );
}

const locationOf = (file) =>
    `${file.assignment_code ? `${file.assignment_code} · ${file.unit} · ${file.year} · ` : 'Folder umum · '}${file.folder}${file.version_number ? ` · v${file.version_number}` : ''}`;

function Badges({ file }) {
    return (
        <span className="flex flex-wrap items-center gap-1">
            <ClassificationBadge value={file.classification} label={file.classification_label} />
            {file.scan_status && <ScanStatusBadge value={file.scan_status} label={file.scan_status_label} />}
            {file.is_archived && <span className="text-ket text-teks-3">Folder diarsipkan</span>}
        </span>
    );
}

export default function Index({ filters, results, options }) {
    return (
        <AppLayout>
            <Head title="Cari berkas" />
            <PageHeader title="Cari berkas" />

            <Card>
                <Filters key={JSON.stringify(filters)} filters={filters} options={options} />

                {results === null ? (
                    <EmptyState inset icon="cari" description="Isi nama berkas atau pilih filter untuk mulai mencari." />
                ) : results.data.length === 0 ? (
                    <EmptyState inset icon="cari" description="Tidak ada berkas yang cocok." />
                ) : (
                    <>
                        <p className="px-6 pt-4 pb-1 text-isi text-teks-2 max-md:px-4">{results.total} berkas ditemukan.</p>
                        <DataTable
                            density="sedang"
                            rows={results.data}
                            columns={[
                                {
                                    header: 'Nama',
                                    width: '36%',
                                    rowHeader: true,
                                    cell: (file) => (
                                        <Link href={`/berkas/${file.id}`} className="tautan break-all">
                                            {file.name}
                                        </Link>
                                    ),
                                },
                                { header: 'Lokasi', width: '40%', cell: locationOf },
                                { header: 'Status', width: '24%', cell: (file) => <Badges file={file} /> },
                            ]}
                            card={(file) => (
                                <CardRow href={`/berkas/${file.id}`} title={<span className="break-all">{file.name}</span>} meta={locationOf(file)}>
                                    <Badges file={file} />
                                </CardRow>
                            )}
                        />
                        <Pagination paginator={results} />
                    </>
                )}
            </Card>
        </AppLayout>
    );
}
