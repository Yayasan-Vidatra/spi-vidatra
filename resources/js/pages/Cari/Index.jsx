import { Head } from '@inertiajs/react';
import Badge from '../../components/Badge';
import ClassificationBadge from '../../components/ClassificationBadge';
import EmptyState from '../../components/EmptyState';
import Field, { Select } from '../../components/Field';
import FilterForm from '../../components/FilterForm';
import { ContentList, ContentRow, FileName } from '../../components/FolderContents';
import PageHeader from '../../components/PageHeader';
import Pagination from '../../components/Pagination';
import { FileTile, UnitBadge } from '../../components/Penanda';
import ScanStatusBadge from '../../components/ScanStatusBadge';
import AppLayout from '../../layouts/AppLayout';

/**
 * Saringan hasil; kata kuncinya diisi di kolom cari di bilah atas dan ikut terkirim.
 */
function Filters({ filters, options }) {
    const activeCount = ['classification', 'unit_id', 'year', 'assignment_id'].filter((key) => filters[key] !== null && filters[key] !== undefined).length;

    return (
        <FilterForm action="/cari" activeCount={activeCount} resetHref={filters.q ? `/cari?q=${encodeURIComponent(filters.q)}` : '/cari'}>
            {filters.q && <input type="hidden" name="q" value={filters.q} />}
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
        </FilterForm>
    );
}

function ResultRow({ file }) {
    return (
        <ContentRow
            icon={<FileTile name={file.name} />}
            title={<FileName file={{ name: file.name, url: `/berkas/${file.id}` }} className="text-isi-besar" />}
            meta={`${file.assignment_code ?? (file.unit ? 'Permintaan tanpa penugasan' : 'Regulasi dan Templat')} › ${file.folder}`}
            badges={
                <>
                    {file.classification === 'rahasia' && <ClassificationBadge value={file.classification} label={file.classification_label} />}
                    {file.scan_status && file.scan_status !== 'bersih' && <ScanStatusBadge value={file.scan_status} label={file.scan_status_label} />}
                    {file.is_archived && <Badge>Folder diarsipkan</Badge>}
                </>
            }
            source={file.unit && <UnitBadge unit={file.unit} />}
            date={file.version_number && `Versi ${file.version_number}`}
        />
    );
}

/**
 * H-13 Cari berkas (US-14): hasil dari berkas yang boleh dilihat pengguna.
 */
export default function Index({ filters, results, options }) {
    return (
        <AppLayout>
            <Head title="Cari berkas" />
            <PageHeader title={filters.q ? `Hasil untuk "${filters.q}"` : 'Cari berkas'} description={results && `${results.total} berkas ditemukan.`} />

            <Filters key={JSON.stringify(filters)} filters={filters} options={options} />

            {results === null ? (
                <EmptyState inset icon="cari" description="Ketik nama berkas di kolom cari di atas, atau pilih saringan." />
            ) : results.data.length === 0 ? (
                <EmptyState inset icon="cari" description="Tidak ada berkas yang cocok." />
            ) : (
                <div>
                    <ContentList sourceLabel="Unit" dateLabel="Versi">
                        {results.data.map((file) => (
                            <ResultRow key={file.id} file={file} />
                        ))}
                    </ContentList>
                    <Pagination paginator={results} />
                </div>
            )}
        </AppLayout>
    );
}
