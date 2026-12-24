import { Head, Link } from '@inertiajs/react';
import { buttonClass } from '../../components/Button';
import Card from '../../components/Card';
import EmptyState from '../../components/EmptyState';
import Ikon from '../../components/Ikon';
import PageHeader from '../../components/PageHeader';
import RequestBatchTable from '../../components/RequestBatchTable';
import Tabs from '../../components/Tabs';
import AppLayout from '../../layouts/AppLayout';

/**
 * H-15 Permintaan Dokumen: daftar aktif dan arsip dengan kemajuan dan tenggat. PIC hanya melihat bagian unit dan bidangnya.
 */
export default function Index({ tab, isUnitView, needsDivision, assignment, batches, can }) {
    const query = assignment ? `penugasan=${assignment.id}` : '';
    const tabs = [
        { key: 'aktif', label: 'Aktif', href: `/permintaan-dokumen${query && `?${query}`}` },
        { key: 'arsip', label: 'Arsip', href: `/permintaan-dokumen?tab=arsip${query && `&${query}`}` },
    ];
    const emptyText = needsDivision
        ? 'Anda belum memegang bidang apa pun, jadi belum ada permintaan yang bisa ditampilkan. Hubungi Kepala SPI agar bidang Anda diatur.'
        : tab === 'arsip'
          ? 'Belum ada permintaan yang selesai.'
          : 'Belum ada permintaan dokumen yang aktif.';

    return (
        <AppLayout>
            <Head title="Permintaan Dokumen" />
            <PageHeader
                title="Permintaan Dokumen"
                description={isUnitView ? 'Dokumen yang diminta SPI dari unit Anda.' : undefined}
                actions={
                    can.create && (
                        <Link href={`/permintaan-dokumen/buat${query && `?${query}`}`} className={buttonClass()}>
                            <Ikon name="tambah" />
                            Buat permintaan
                        </Link>
                    )
                }
            />

            <Card>
                <div className="flex flex-wrap items-center gap-3 border-b border-garis-dalam px-6 py-4 max-md:px-4">
                    <Tabs label="Status permintaan" items={tabs} active={tab} />
                    {assignment && (
                        <span className="text-isi text-teks-2">
                            Penugasan {assignment.code} ·{' '}
                            <Link href="/permintaan-dokumen" className="tautan">
                                Tampilkan semua
                            </Link>
                        </span>
                    )}
                </div>

                {batches.length === 0 ? (
                    <EmptyState inset icon="dokumen" description={emptyText} />
                ) : (
                    <RequestBatchTable batches={batches} isUnitView={isUnitView} />
                )}
            </Card>
        </AppLayout>
    );
}
