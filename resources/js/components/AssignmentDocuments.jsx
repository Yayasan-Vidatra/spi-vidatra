import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { RowMenu } from './ActionMenu';
import Alert from './Alert';
import Badge from './Badge';
import Button, { buttonClass } from './Button';
import Card from './Card';
import ClassificationBadge from './ClassificationBadge';
import Dropzone from './Dropzone';
import EmptyState from './EmptyState';
import EncryptionStatusBadge from './EncryptionStatusBadge';
import Field, { Input, Select } from './Field';
import { formatBytes, formatDate, formatDateTime, formatDay } from './fileFormat';
import { ContentList, ContentRow, DetailPanel, DialogForm, FileDetails, FileName, FolderRow, hasRoomForPanel, MoveField } from './FolderContents';
import { descendantIds, folderTree } from './folderTree';
import Ikon from './Ikon';
import Modal from './Modal';
import { FileTile, UnitBadge } from './Penanda';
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
function LinkRow({ item: link, isSelected, onAction, onSelect }) {
    if (!link.is_accessible) {
        return (
            <li className="flex min-h-15 items-center gap-3.5 px-3 text-isi text-teks-3 max-md:px-1">
                <span className="flex w-[42px] justify-center">
                    <Ikon name="gembok" size={20} />
                </span>
                Dokumen tidak dapat dibuka
            </li>
        );
    }

    return (
        <ContentRow
            icon={<FileTile name={link.extension} />}
            title={<FileName file={link} className="text-isi-besar" />}
            meta={`versi ${link.version_number} · ${formatBytes(link.size)}`}
            badges={
                <>
                    {link.classification === 'rahasia' && <ClassificationBadge value={link.classification} label={link.classification_label} />}
                    {link.is_reopened && <Badge tone="peringatan">Sedang diperbaiki unit</Badge>}
                    {link.newer_version_number && <Badge tone="peringatan">Ada versi {link.newer_version_number}</Badge>}
                </>
            }
            source={
                <>
                    <UnitBadge unit={link.unit} />
                    {link.division}
                </>
            }
            date={formatDay(link.linked_at)}
            menu={
                <RowMenu
                    name={link.name}
                    actions={[
                        { label: 'Rincian', icon: 'dokumen', onClick: onSelect },
                        link.can.update && link.newer_version_number && { label: `Pakai versi ${link.newer_version_number}`, icon: 'centang', onClick: () => onAction('update-link', link) },
                        link.can.remove && { label: 'Lepas', icon: 'tautan', danger: true, onClick: () => onAction('remove-link', link) },
                    ]}
                />
            }
            isSelected={isSelected}
            onSelect={onSelect}
        />
    );
}

function FileRow({ item: file, isSelected, onAction, onSelect }) {
    return (
        <ContentRow
            icon={<FileTile name={file.name} />}
            title={<FileName file={{ ...file, url: `/berkas/${file.id}` }} className="text-isi-besar" />}
            meta={`v${file.version_number} · ${formatBytes(file.size)}${file.provenance ? ` · ${file.provenance}` : ''}`}
            badges={
                <>
                    {file.classification === 'rahasia' && <ClassificationBadge value={file.classification} label={file.classification_label} />}
                    {file.scan_status !== 'bersih' && <ScanStatusBadge value={file.scan_status} label={file.scan_status_label} />}
                    <EncryptionStatusBadge value={file.encryption_status} label={file.encryption_status_label} />
                </>
            }
            source={file.uploader}
            date={formatDay(file.uploaded_at)}
            menu={
                <RowMenu
                    name={file.name}
                    actions={[
                        { label: 'Rincian', icon: 'dokumen', onClick: onSelect },
                        file.can.delete && { label: 'Hapus', icon: 'sampah', danger: true, onClick: () => onAction('delete-file', file) },
                    ]}
                />
            }
            isSelected={isSelected}
            onSelect={onSelect}
        />
    );
}

/**
 * Rincian dokumen unit atau berkas yang dipilih di daftar, dengan tindakan yang sama seperti menu barisnya.
 */
function EntryDetails({ entry, onAction }) {
    const { kind, item } = entry;

    if (kind === 'tautan') {
        return (
            <FileDetails
                file={item}
                facts={[
                    ['Asal', `${item.unit}, ${item.division}`],
                    ['Versi', `Versi ${item.version_number}`],
                    ['Ukuran', formatBytes(item.size)],
                    ['Label', item.classification_label],
                    ['Ditambahkan', `${item.linked_by}, ${formatDateTime(item.linked_at)}`],
                ]}
                actions={
                    <>
                        <Link href={item.url} className={buttonClass()}>
                            Buka
                        </Link>
                        {item.can.remove && (
                            <Button variant="secondary" aria-label={`Lepas ${item.name}`} onClick={() => onAction('remove-link', item)}>
                                Lepas
                            </Button>
                        )}
                    </>
                }
            >
                {item.newer_version_number && (
                    <Alert tone="peringatan" role="note" className="flex flex-col items-start gap-3 py-4 text-isi">
                        <span>
                            Unit mengirim <strong>versi {item.newer_version_number}</strong> yang sudah diterima. Folder ini masih memakai versi {item.version_number}.
                        </span>
                        {item.can.update && (
                            <Button size="sm" variant="peringatan" onClick={() => onAction('update-link', item)}>
                                Pakai versi {item.newer_version_number}
                            </Button>
                        )}
                    </Alert>
                )}
                {item.is_reopened && (
                    <Alert tone="peringatan" role="note" className="text-isi">
                        Dokumen ini dibuka lagi untuk diperbaiki unit. Folder ini tetap membuka versi {item.version_number}.
                    </Alert>
                )}
            </FileDetails>
        );
    }

    return (
        <FileDetails
            file={item}
            facts={[
                ['Diunggah', `${item.uploader}, ${formatDateTime(item.uploaded_at)}`],
                ['Asal', item.provenance],
                ['Versi', `Versi ${item.version_number}`],
                ['Ukuran', formatBytes(item.size)],
                ['Label', item.classification_label],
                ['Antivirus', item.scan_status_label],
            ]}
            actions={
                <>
                    <Link href={`/berkas/${item.id}`} className={buttonClass()}>
                        Buka
                    </Link>
                    {item.can.delete && (
                        <Button variant="danger-outline" aria-label={`Hapus ${item.name}`} onClick={() => onAction('delete-file', item)}>
                            Hapus
                        </Button>
                    )}
                </>
            }
        />
    );
}

/**
 * Satu dialog untuk semua tindakan folder, berkas, dan tautan; `dialog` berisi `{ type, target }`.
 */
function ActionDialog({ dialog, folder, assignmentUrl, tree, onAction, onDone }) {
    const { type, target } = dialog ?? {};
    const folderUrl = (entry) => `${assignmentUrl}/folder/${entry.id}`;

    const dialogs = {
        details: () => ({ title: 'Rincian', body: <EntryDetails entry={target} onAction={onAction} /> }),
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
            title: `Pakai versi ${target.newer_version_number}?`,
            body: (
                <DialogForm action={`${assignmentUrl}/tautan/${target.id}`} method="patch" submitLabel={`Pakai versi ${target.newer_version_number}`} onDone={onDone}>
                    <p className="text-isi break-words text-teks-2">
                        {target.name} ({target.unit}) di folder ini akan membuka versi {target.newer_version_number}, bukan lagi versi {target.version_number}. Perubahannya tercatat di log audit.
                    </p>
                </DialogForm>
            ),
        }),
        'remove-link': () => ({
            title: 'Lepas dari folder ini?',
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
export function trailOf(folder, folders) {
    const byId = new Map(folders.map((entry) => [entry.id, entry]));
    const trail = [];

    for (let current = folder; current; current = byId.get(current.parent_id)) {
        trail.unshift(current);
    }

    return trail;
}

export const pickFiles = () => document.getElementById(UploadInputId)?.click();

/**
 * Tab Dokumen di H-05 (US-54): daftar folder, lalu isi satu folder, dengan tampilan dan tombol yang sama seperti Permintaan
 * Dokumen. `folder` adalah folder yang dibuka, atau null untuk daftar folder teratas; judul dan tombol utamanya di kepala
 * halaman. `dialog` dipegang halaman karena tombol "Baru" juga membukanya.
 */
export default function AssignmentDocuments({ assignment, folders, folder: opened, requestsFolderId, requests, requestCount, archivedFolders, uploadRules, createRequest, dialog, onDialog }) {
    const [selectedKey, setSelectedKey] = useState(null);
    const assignmentUrl = `/penugasan/${assignment.id}`;
    const openDialog = (type, target = null) => onDialog({ type, target });
    const tree = folderTree(folders);
    const folder = opened ? folders.find((entry) => entry.id === opened.id) : null;
    const isRequestsFolder = folder !== null && folder.id === requestsFolderId;
    const subfolders = folder ? folders.filter((entry) => entry.parent_id === folder.id) : tree.ordered.filter((entry) => entry.depth === 0).map((entry) => entry.folder);
    const files = opened?.files ?? [];
    const links = opened?.links ?? [];
    const isEmpty = subfolders.length === 0 && files.length === 0 && links.length === 0;

    const entries = [...links.map((item) => ({ kind: 'tautan', item })), ...files.map((item) => ({ kind: 'berkas', item }))].map((entry) => ({ ...entry, key: `${entry.kind}-${entry.item.id}` }));
    const selected = entries.find((entry) => entry.key === selectedKey && entry.item.is_accessible !== false);
    const showDetails = (entry) => (hasRoomForPanel() ? setSelectedKey(entry.key) : openDialog('details', entry));

    const countOf = (entry) => {
        if (entry.id === requestsFolderId) {
            return `${requestCount} permintaan`;
        }

        return entry.link_count > 0 ? `${entry.file_count} berkas · ${entry.link_count} dokumen unit` : `${entry.file_count} berkas`;
    };

    const folderActions = (entry) => [
        entry.can.rename && { label: 'Ubah nama', onClick: () => openDialog('rename-folder', entry) },
        entry.can.move && moveTargets(entry, tree).length > 0 && { label: 'Pindahkan', onClick: () => openDialog('move-folder', entry) },
        entry.can.changeLabel && entry.allowed_labels.length > 1 && { label: 'Ubah label', onClick: () => openDialog('label-folder', entry) },
        entry.can.archive && { label: 'Arsipkan', danger: true, onClick: () => openDialog('archive-folder', entry) },
    ];

    const purpose = folder?.description ? ` Isinya: ${folder.description}.` : '';
    const emptyText = !folder ? 'Belum ada folder yang bisa Anda lihat.' : `Folder ini masih kosong.${purpose}`;

    return (
        <>
            {isRequestsFolder && (
                <section className="flex flex-col gap-3">
                    <h2 className="text-judul font-bold">Permintaan terkait</h2>
                    <Card>
                        {requests.length === 0 ? (
                            <EmptyState inset icon="masuk" description="Belum ada permintaan dokumen untuk penugasan ini. Buat permintaan untuk meminta dokumen dari unit.">
                                {createRequest && <div className="mt-2">{createRequest}</div>}
                            </EmptyState>
                        ) : (
                            <RequestBatchTable batches={requests} showAssignment={false} />
                        )}
                    </Card>
                </section>
            )}

            {/* key: progres unggahan tidak ikut pindah ke folder lain. */}
            <div key={folder?.id ?? 'semua'} className="flex items-stretch gap-6">
                <section aria-label={folder ? `Isi ${folder.name}` : 'Folder'} className="flex min-w-0 flex-1 flex-col gap-4">
                    {isRequestsFolder && <h2 className="text-judul font-bold">Berkas lain di folder ini</h2>}
                    {isEmpty ? (
                        <EmptyState inset icon="folder" description={isRequestsFolder ? 'Belum ada berkas lain di folder ini.' : emptyText} />
                    ) : (
                        <ContentList sourceLabel={folder ? 'Dari' : 'Isi'} dateLabel={folder ? 'Ditambahkan' : ''}>
                            {subfolders.map((entry) => (
                                <FolderRow
                                    key={`folder-${entry.id}`}
                                    folder={entry}
                                    href={`${assignmentUrl}?folder=${entry.id}`}
                                    count={countOf(entry)}
                                    note={folder ? undefined : entry.description}
                                    actions={folderActions(entry)}
                                />
                            ))}
                            {entries.map((entry) => {
                                const Row = entry.kind === 'tautan' ? LinkRow : FileRow;

                                return <Row key={entry.key} item={entry.item} isSelected={entry === selected} onAction={openDialog} onSelect={() => showDetails(entry)} />;
                            })}
                        </ContentList>
                    )}
                    {folder && opened.can.upload && <Dropzone uploadUrl={`/folder/${folder.id}/berkas`} rules={uploadRules} inputId={UploadInputId} />}
                </section>

                {selected && (
                    <DetailPanel label="Rincian" onClose={() => setSelectedKey(null)}>
                        <EntryDetails entry={selected} onAction={openDialog} />
                    </DetailPanel>
                )}
            </div>

            {/* Di bawah isi folder, supaya berkasnya yang terlihat lebih dulu. */}
            {folder && <SharePanel key={`bagikan-${folder.id}`} sharing={opened.sharing} kartu />}

            {!folder && archivedFolders.length > 0 && (
                <details className="rounded-kartu border border-garis bg-permukaan px-6 text-isi text-teks-2 max-md:px-4">
                    <summary className="flex min-h-kontrol cursor-pointer items-center font-semibold text-teks">Folder diarsipkan ({archivedFolders.length})</summary>
                    <ul className="flex list-disc flex-col gap-1 pb-4 pl-5">
                        {archivedFolders.map((entry) => (
                            <li key={entry.id}>
                                {entry.name} · diarsipkan {formatDate(entry.archived_at)}
                            </li>
                        ))}
                    </ul>
                </details>
            )}

            <ActionDialog dialog={dialog} folder={folder} assignmentUrl={assignmentUrl} tree={tree} onAction={openDialog} onDone={() => onDialog(null)} />
        </>
    );
}
