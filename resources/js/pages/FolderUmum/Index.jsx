import { Head } from '@inertiajs/react';
import ClassificationBadge from '../../components/ClassificationBadge';
import EmptyState from '../../components/EmptyState';
import FolderFiles from '../../components/FolderFiles';
import FolderNav from '../../components/FolderNav';
import PageHeader from '../../components/PageHeader';
import AppLayout from '../../layouts/AppLayout';

export default function Index({ folders, selectedFolder, uploadRules }) {
    const selected = folders.find((folder) => folder.id === selectedFolder?.id);

    return (
        <AppLayout>
            <Head title="Regulasi dan Templat" />
            <PageHeader title="Regulasi dan Templat" description="Peraturan yayasan, SOP, piagam audit, dan format kerja SPI. Dikelola oleh Kepala SPI." />

            {folders.length === 0 ? (
                <EmptyState icon="folder" description="Belum ada folder yang bisa Anda lihat." />
            ) : (
                <div className="flex flex-wrap items-start gap-6">
                    <FolderNav
                        label="Folder umum"
                        items={folders.map((folder) => ({
                            id: folder.id,
                            label: folder.name,
                            href: `/folder-umum?folder=${folder.id}`,
                            depth: 0,
                            aside: <ClassificationBadge value={folder.classification} label={folder.classification_label} />,
                            asideText: folder.classification_label,
                        }))}
                        activeId={selectedFolder?.id}
                        visit={{ only: ['selectedFolder'], preserveState: true }}
                    />
                    <div className="flex min-w-0 flex-[999_1_560px] flex-col gap-6">
                        <FolderFiles
                            folder={selectedFolder}
                            uploadRules={uploadRules}
                            badge={selected && <ClassificationBadge value={selected.classification} label={selected.classification_label} />}
                        />
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
