import { Head } from '@inertiajs/react';
import { useState } from 'react';
import Button from '../../components/Button';
import ClassificationBadge from '../../components/ClassificationBadge';
import Dropzone from '../../components/Dropzone';
import EmptyState from '../../components/EmptyState';
import { DeleteFileForm, FileEntryDetails, FileRow } from '../../components/FileEntries';
import { ContentList, DetailPanel, hasRoomForPanel } from '../../components/FolderContents';
import FolderNav from '../../components/FolderNav';
import Ikon from '../../components/Ikon';
import Modal from '../../components/Modal';
import PageHeader from '../../components/PageHeader';
import SharePanel from '../../components/SharePanel';
import AppLayout from '../../layouts/AppLayout';

const UploadInputId = 'unggah-berkas';
const pickFiles = () => document.getElementById(UploadInputId)?.click();

/**
 * Isi satu folder umum, dengan daftar, rincian, dan area unggah yang sama seperti di penugasan.
 */
function FolderContent({ folder, uploadRules }) {
    const [selectedId, setSelectedId] = useState(null);
    const [dialog, setDialog] = useState(null);
    const openDialog = (type, file) => setDialog({ type, file });
    const selected = folder.files.find((file) => file.id === selectedId);
    const showDetails = (file) => (hasRoomForPanel() ? setSelectedId(file.id) : openDialog('details', file));

    return (
        <div className="flex min-w-0 flex-1 flex-col gap-6">
            <div className="flex items-stretch gap-6">
                <section aria-label={`Isi ${folder.name}`} className="flex min-w-0 flex-1 flex-col gap-4">
                    {folder.is_locked && <p className="text-isi text-teks-3">Terkunci, baca saja.</p>}
                    {folder.files.length === 0 ? (
                        <EmptyState inset icon="dokumen" description="Belum ada berkas di folder ini." />
                    ) : (
                        <ContentList sourceLabel="Diunggah oleh" dateLabel="Diunggah">
                            {folder.files.map((file) => (
                                <FileRow key={file.id} item={file} isSelected={file === selected} onAction={openDialog} onSelect={() => showDetails(file)} />
                            ))}
                        </ContentList>
                    )}
                    {folder.can.upload && <Dropzone uploadUrl={`/folder/${folder.id}/berkas`} rules={uploadRules} inputId={UploadInputId} />}
                </section>
                {selected && (
                    <DetailPanel label="Rincian" onClose={() => setSelectedId(null)}>
                        <FileEntryDetails file={selected} onAction={openDialog} />
                    </DetailPanel>
                )}
            </div>
            <SharePanel sharing={folder.sharing} kartu />
            <Modal open={dialog !== null} onClose={() => setDialog(null)} title={dialog?.type === 'delete-file' ? 'Hapus berkas ini?' : 'Rincian'}>
                {dialog?.type === 'delete-file' && <DeleteFileForm file={dialog.file} onDone={() => setDialog(null)} />}
                {dialog?.type === 'details' && <FileEntryDetails file={dialog.file} onAction={openDialog} />}
            </Modal>
        </div>
    );
}

export default function Index({ folders, selectedFolder, uploadRules }) {
    const selected = folders.find((folder) => folder.id === selectedFolder?.id);
    const canUpload = selectedFolder?.can.upload;

    return (
        <AppLayout newActions={[canUpload && { label: 'Unggah berkas', icon: 'unggah', onClick: pickFiles }]}>
            <Head title="Regulasi dan Templat" />
            <PageHeader
                title={selected?.name ?? 'Regulasi dan Templat'}
                badge={selected && <ClassificationBadge value={selected.classification} label={selected.classification_label} />}
                description="Peraturan yayasan, SOP, piagam audit, dan format kerja SPI. Dikelola oleh Kepala SPI."
                actions={
                    canUpload && (
                        <Button onClick={pickFiles}>
                            <Ikon name="unggah" />
                            Unggah
                        </Button>
                    )
                }
            />

            {folders.length === 0 ? (
                <EmptyState icon="folder" description="Belum ada folder yang bisa Anda lihat." />
            ) : (
                <div className="flex items-start gap-6 max-lg:flex-col max-lg:items-stretch">
                    <FolderNav
                        label="Folder umum"
                        items={folders.map((folder) => ({ id: folder.id, label: folder.name, href: `/folder-umum?folder=${folder.id}` }))}
                        activeId={selectedFolder?.id}
                        visit={{ only: ['selectedFolder'], preserveState: true }}
                    />
                    {selectedFolder ? (
                        // key: rincian dan progres unggahan tidak ikut pindah ke folder lain.
                        <FolderContent key={selectedFolder.id} folder={selectedFolder} uploadRules={uploadRules} />
                    ) : (
                        <EmptyState inset icon="folder" description="Pilih folder untuk melihat berkasnya." />
                    )}
                </div>
            )}
        </AppLayout>
    );
}
