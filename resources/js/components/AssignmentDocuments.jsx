import { Link } from '@inertiajs/react';
import { useState } from 'react';
import Badge from './Badge';
import Button, { buttonClass } from './Button';
import Card, { CardHeader } from './Card';
import ClassificationBadge from './ClassificationBadge';
import Dropzone from './Dropzone';
import EmptyState from './EmptyState';
import EncryptionStatusBadge from './EncryptionStatusBadge';
import Field, { Input, Select } from './Field';
import { formatBytes, formatDate, formatDateTime } from './fileFormat';
import { DialogForm, FileName, FolderRow, MoveField, RowActions } from './FolderContents';
import { descendantIds, folderTree } from './folderTree';
import Ikon from './Ikon';
import Modal from './Modal';
import RequestBatchTable from './RequestBatchTable';
import ScanStatusBadge from './ScanStatusBadge';
import SharePanel from './SharePanel';

const UploadInputId = 'unggah-berkas';
const labelNames = { umum: 'Umum', internal: 'Internal', rahasia: 'Rahasia' };

function LabelField({ options, value }) {
    return (
        <Field label="Label">
            <Select name="classification" defaultValue={value}>
                {options.map((label) => (
                    <option key={label} value={label}>
                        {labelNames[label]}
                    </option>
                ))}
            </Select>
        </Field>
    );
}

/**
 * Tautan ke satu versi dokumen unit (US-51, US-52). Yang dokumen aslinya tidak boleh dibuka hanya terlihat ada.
 */
function LinkRow({ link, onAction }) {
    if (!link.is_accessible) {
        return (
            <li className="flex items-center gap-2.5 px-6 py-3.5 text-isi text-teks-3 max-md:px-4">
                <Ikon name="gembok" />
                Dokumen tidak dapat dibuka
            </li>
        );
    }

    return (
        <li className="flex flex-col gap-2 px-6 py-3.5 max-md:px-4">
            <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                <div className="flex min-w-0 flex-[1_1_260px] flex-col gap-1">
                    <FileName file={link} className="text-isi" />
                    <span className="text-ket text-teks-3">
                        {link.unit} · {link.division} · versi {link.version_number} · {formatBytes(link.size)}
                    </span>
                    <span className="text-ket text-teks-3">
                        Ditautkan {link.linked_by}, {formatDateTime(link.linked_at)}
                    </span>
                </div>
                <div className="flex flex-wrap items-center gap-1.5">
                    {link.classification === 'rahasia' && <ClassificationBadge value={link.classification} label={link.classification_label} />}
                    <Badge tone="aksen">Tautan</Badge>
                    {link.is_reopened && <Badge tone="peringatan">Sedang diperbaiki unit</Badge>}
                    {link.newer_version_number && <Badge tone="peringatan">Ada versi {link.newer_version_number}</Badge>}
                </div>
            </div>
            {link.is_reopened && <p className="text-ket text-teks-2">Dokumen ini dibuka lagi untuk diperbaiki. Tautan tetap membuka versi {link.version_number}.</p>}
            <div className="flex flex-wrap gap-x-4 empty:hidden">
                <RowActions
                    actions={[
                        link.can.update && link.newer_version_number && { label: 'Perbarui tautan', name: link.name, onClick: () => onAction('update-link', link) },
                        link.can.remove && { label: 'Lepas tautan', name: link.name, danger: true, onClick: () => onAction('remove-link', link) },
                    ]}
                />
            </div>
        </li>
    );
}

function FileRow({ file, onAction }) {
    return (
        <li className="flex flex-col gap-2 px-6 py-3.5 max-md:px-4">
            <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                <div className="flex min-w-0 flex-[1_1_260px] flex-col gap-1">
                    <FileName file={{ ...file, url: `/berkas/${file.id}` }} className="text-isi" />
                    <span className="text-ket text-teks-3">
                        v{file.version_number} · {formatBytes(file.size)} · {file.uploader} · {formatDateTime(file.uploaded_at)}
                    </span>
                    {file.provenance && <span className="text-ket text-teks-3">{file.provenance}</span>}
                </div>
                <div className="flex flex-wrap items-center gap-1.5">
                    {file.classification === 'rahasia' && <ClassificationBadge value={file.classification} label={file.classification_label} />}
                    <ScanStatusBadge value={file.scan_status} label={file.scan_status_label} />
                    <EncryptionStatusBadge value={file.encryption_status} label={file.encryption_status_label} />
                </div>
            </div>
            <div className="flex flex-wrap gap-x-4 empty:hidden">
                <RowActions actions={[file.can.delete && { label: 'Hapus', name: file.name, danger: true, onClick: () => onAction('delete-file', file) }]} />
            </div>
        </li>
    );
}

/**
 * Satu dialog untuk semua tindakan folder, berkas, dan tautan; `dialog` berisi `{ type, target }`.
 */
function ActionDialog({ dialog, folder, assignmentUrl, tree, onDone }) {
    const { type, target } = dialog ?? {};
    const folderUrl = (entry) => `${assignmentUrl}/folder/${entry.id}`;

    const dialogs = {
        'new-folder': () => ({
            title: 'Folder baru',
            body: (
                <DialogForm action={`${assignmentUrl}/folder`} method="post" submitLabel="Buat folder" onDone={onDone}>
                    <input type="hidden" name="parent_id" value={folder.id} />
                    <Field label="Nama folder">
                        <Input name="name" maxLength={100} autoFocus />
                    </Field>
                    <LabelField options={folder.allowed_child_labels} value={folder.classification} />
                </DialogForm>
            ),
        }),
        'rename-folder': () => ({
            title: 'Ubah nama folder',
            body: (
                <DialogForm action={folderUrl(target)} method="patch" submitLabel="Simpan" onDone={onDone}>
                    <Field label="Nama folder">
                        <Input name="name" maxLength={100} defaultValue={target.name} autoFocus />
                    </Field>
                </DialogForm>
            ),
        }),
        'move-folder': () => ({
            title: `Pindahkan folder ${target.name}`,
            body: (
                <DialogForm action={folderUrl(target)} method="patch" submitLabel="Pindahkan" onDone={onDone}>
                    <MoveField name="parent_id" targets={moveTargets(target, tree)} />
                </DialogForm>
            ),
        }),
        'label-folder': () => ({
            title: `Ubah label ${target.name}`,
            body: (
                <DialogForm action={folderUrl(target)} method="patch" submitLabel="Simpan label" onDone={onDone}>
                    <LabelField options={target.allowed_labels} value={target.classification} />
                </DialogForm>
            ),
        }),
        'archive-folder': () => ({
            title: 'Arsipkan folder ini beserta isinya?',
            body: (
                <DialogForm action={`${folderUrl(target)}/arsip`} method="post" submitLabel="Ya, arsipkan" danger onDone={onDone}>
                    <p className="text-isi break-words text-teks-2">{target.name}</p>
                </DialogForm>
            ),
        }),
        'delete-file': () => ({
            title: 'Hapus berkas ini?',
            body: (
                <DialogForm action={`/berkas/${target.id}`} method="delete" submitLabel="Ya, hapus" danger onDone={onDone}>
                    <p className="text-isi break-all text-teks-2">{target.name}</p>
                    <p className="text-ket text-teks-3">Berkas masuk Tempat Sampah dan bisa dipulihkan Kepala SPI atau Dewan Pengawas.</p>
                </DialogForm>
            ),
        }),
        'update-link': () => ({
            title: 'Perbarui tautan?',
            body: (
                <DialogForm action={`${assignmentUrl}/tautan/${target.id}`} method="patch" submitLabel={`Pakai versi ${target.newer_version_number}`} onDone={onDone}>
                    <p className="text-isi break-words text-teks-2">
                        {target.name} ({target.unit}) di folder ini akan membuka versi {target.newer_version_number}, bukan lagi versi {target.version_number}. Perubahannya tercatat di log audit.
                    </p>
                </DialogForm>
            ),
        }),
        'remove-link': () => ({
            title: 'Lepas tautan ini?',
            body: (
                <DialogForm action={`${assignmentUrl}/tautan/${target.id}`} method="delete" submitLabel="Ya, lepas" danger onDone={onDone}>
                    <p className="text-isi break-words text-teks-2">
                        {target.name} ({target.unit}) tidak lagi tampil di folder ini. Dokumen aslinya tetap ada di Permintaan Dokumen.
                    </p>
                </DialogForm>
            ),
        }),
    };
    const current = dialog ? dialogs[type]() : null;

    return (
        <Modal open={dialog !== null} onClose={onDone} title={current?.title}>
            {current?.body}
        </Modal>
    );
}

function moveTargets(folder, { ordered, childrenByParent }) {
    const excluded = descendantIds(folder.id, childrenByParent);

    return ordered.map((entry) => entry.folder).filter((target) => target.can.createSubfolder && !excluded.has(target.id) && target.id !== folder.parent_id);
}

/**
 * Jejak dari folder teratas sampai folder ini.
 */
function trailOf(folder, folders) {
    const byId = new Map(folders.map((entry) => [entry.id, entry]));
    const trail = [];

    for (let current = folder; current; current = byId.get(current.parent_id)) {
        trail.unshift(current);
    }

    return trail;
}

/**
 * Tab Dokumen di H-05 (US-54): daftar folder, lalu isi satu folder, dengan tampilan dan tombol yang sama seperti Permintaan
 * Dokumen. `folder` adalah folder yang dibuka, atau null untuk daftar folder teratas.
 */
export default function AssignmentDocuments({ assignment, folders, folder: opened, requestsFolderId, requests, requestCount, archivedFolders, uploadRules, can }) {
    const [dialog, setDialog] = useState(null);
    const assignmentUrl = `/penugasan/${assignment.id}`;
    const openDialog = (type, target = null) => setDialog({ type, target });
    const tree = folderTree(folders);
    const folder = opened ? folders.find((entry) => entry.id === opened.id) : null;
    const isRequestsFolder = folder !== null && folder.id === requestsFolderId;
    const subfolders = folder ? folders.filter((entry) => entry.parent_id === folder.id) : tree.ordered.filter((entry) => entry.depth === 0).map((entry) => entry.folder);
    const files = opened?.files ?? [];
    const links = opened?.links ?? [];
    const isEmpty = subfolders.length === 0 && files.length === 0 && links.length === 0;
    const folderHref = (entry) => `${assignmentUrl}?folder=${entry.id}`;

    const countOf = (entry) => {
        if (entry.id === requestsFolderId) {
            return `${requestCount} permintaan`;
        }

        return entry.link_count > 0 ? `${entry.file_count} berkas · ${entry.link_count} tautan` : `${entry.file_count} berkas`;
    };

    const folderActions = (entry) => [
        entry.can.rename && { label: 'Ubah nama', name: `folder ${entry.name}`, onClick: () => openDialog('rename-folder', entry) },
        entry.can.move && moveTargets(entry, tree).length > 0 && { label: 'Pindahkan', name: `folder ${entry.name}`, onClick: () => openDialog('move-folder', entry) },
        entry.can.changeLabel && entry.allowed_labels.length > 1 && { label: 'Ubah label', name: `folder ${entry.name}`, onClick: () => openDialog('label-folder', entry) },
        entry.can.archive && { label: 'Arsipkan', name: `folder ${entry.name}`, danger: true, onClick: () => openDialog('archive-folder', entry) },
    ];

    const createRequestButton = isRequestsFolder && can.createRequest && (
        <Link href={`/permintaan-dokumen/buat?penugasan=${assignment.id}`} className={buttonClass({ size: 'sm' })}>
            <Ikon name="tambah" />
            Buat permintaan
        </Link>
    );

    const buttons = folder && (
        <>
            {folder.can.createSubfolder && (
                <Button size="sm" variant="secondary" onClick={() => openDialog('new-folder')}>
                    <Ikon name="tambah" />
                    Folder baru
                </Button>
            )}
            {opened.can.link && (
                <Link href={`${assignmentUrl}/folder/${folder.id}/tautkan`} className={buttonClass({ size: 'sm', variant: 'secondary' })}>
                    <Ikon name="dokumen" />
                    Tautkan dokumen
                </Link>
            )}
            {opened.can.upload && (
                <Button size="sm" variant={isRequestsFolder ? 'secondary' : 'primary'} onClick={() => document.getElementById(UploadInputId)?.click()}>
                    <Ikon name="unggah" />
                    Unggah berkas
                </Button>
            )}
        </>
    );

    const purpose = folder?.description ? ` Isinya: ${folder.description}.` : '';
    const emptyText = !folder ? 'Belum ada folder yang bisa Anda lihat.' : `Folder ini masih kosong.${purpose}`;

    return (
        <>
            {folder && (
                <nav aria-label="Jejak folder" className="flex flex-wrap items-center gap-x-1.5 text-isi text-teks-3">
                    <Link href={assignmentUrl} className="tautan">
                        Semua folder
                    </Link>
                    {trailOf(folder, folders).map((entry) => (
                        <span key={entry.id} className="break-words">
                            /{' '}
                            {entry.id === folder.id ? (
                                entry.name
                            ) : (
                                <Link href={folderHref(entry)} className="tautan">
                                    {entry.name}
                                </Link>
                            )}
                        </span>
                    ))}
                </nav>
            )}

            {isRequestsFolder && (
                <Card>
                    <CardHeader title="Permintaan terkait" actions={createRequestButton} />
                    {requests.length === 0 ? (
                        <div className="border-t border-garis-dalam">
                            <EmptyState inset icon="dokumen" description="Belum ada permintaan dokumen untuk penugasan ini. Buat permintaan untuk meminta dokumen dari unit.">
                                {createRequestButton && <div className="mt-2">{createRequestButton}</div>}
                            </EmptyState>
                        </div>
                    ) : (
                        <RequestBatchTable batches={requests} showAssignment={false} topBorder />
                    )}
                </Card>
            )}

            {/* key: progres unggahan tidak ikut pindah ke folder lain. */}
            <Card key={folder?.id ?? 'semua'}>
                <CardHeader
                    title={folder ? (isRequestsFolder ? 'Berkas lain di folder ini' : folder.name) : 'Folder'}
                    badge={
                        folder && (
                            <>
                                <ClassificationBadge value={folder.classification} label={folder.classification_label} />
                                {opened.is_locked && <span className="text-ket text-teks-3">Terkunci, baca saja</span>}
                            </>
                        )
                    }
                    actions={buttons}
                />
                {folder && opened.can.upload && (
                    <div className="px-6 pb-5 max-md:px-4 max-md:pb-4">
                        <Dropzone uploadUrl={`/folder/${folder.id}/berkas`} rules={uploadRules} inputId={UploadInputId} />
                    </div>
                )}
                {isEmpty ? (
                    <div className="border-t border-garis-dalam">
                        <EmptyState inset icon="folder" description={isRequestsFolder ? 'Belum ada berkas lain di folder ini.' : emptyText}>
                            {buttons && !isRequestsFolder && <div className="mt-2 flex flex-wrap justify-center gap-2 empty:hidden">{buttons}</div>}
                        </EmptyState>
                    </div>
                ) : (
                    <ul className="divide-y divide-garis-dalam border-t border-garis-dalam">
                        {subfolders.map((entry) => (
                            <FolderRow
                                key={`folder-${entry.id}`}
                                folder={entry}
                                href={folderHref(entry)}
                                count={countOf(entry)}
                                note={folder ? undefined : entry.description}
                                actions={folderActions(entry)}
                            />
                        ))}
                        {links.map((link) => (
                            <LinkRow key={`tautan-${link.id}`} link={link} onAction={openDialog} />
                        ))}
                        {files.map((file) => (
                            <FileRow key={`berkas-${file.id}`} file={file} onAction={openDialog} />
                        ))}
                    </ul>
                )}
            </Card>

            {/* Di bawah isi folder, supaya berkasnya yang terlihat lebih dulu. */}
            {folder && <SharePanel key={`bagikan-${folder.id}`} sharing={opened.sharing} kartu />}

            {!folder && archivedFolders.length > 0 && (
                <details className="rounded-kartu border border-garis bg-permukaan px-6 text-isi text-teks-2 max-md:px-4">
                    <summary className="flex min-h-kontrol cursor-pointer items-center font-medium text-teks">Folder diarsipkan ({archivedFolders.length})</summary>
                    <ul className="flex list-disc flex-col gap-1 pb-4 pl-5">
                        {archivedFolders.map((entry) => (
                            <li key={entry.id}>
                                {entry.name} · diarsipkan {formatDate(entry.archived_at)}
                            </li>
                        ))}
                    </ul>
                </details>
            )}

            <ActionDialog dialog={dialog} folder={folder} assignmentUrl={assignmentUrl} tree={tree} onDone={() => setDialog(null)} />
        </>
    );
}
