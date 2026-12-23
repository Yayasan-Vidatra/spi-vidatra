import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import Badge from '../../components/Badge';
import Button from '../../components/Button';
import Card, { CardHeader } from '../../components/Card';
import ClassificationBadge from '../../components/ClassificationBadge';
import DueDate from '../../components/DueDate';
import Dropzone from '../../components/Dropzone';
import EmptyState from '../../components/EmptyState';
import Field, { Input, Select } from '../../components/Field';
import { formatBytes, formatDateTime } from '../../components/fileFormat';
import { descendantIds, folderTree } from '../../components/FolderActions';
import Ikon from '../../components/Ikon';
import Modal from '../../components/Modal';
import PageHeader from '../../components/PageHeader';
import RequestItemCard from '../../components/RequestItemCard';
import RequestItemStatusBadge from '../../components/RequestItemStatusBadge';
import { ReopenForm, ReviewForm, ReviewNotes } from '../../components/RequestReview';
import ScanStatusBadge from '../../components/ScanStatusBadge';
import AppLayout from '../../layouts/AppLayout';

const UploadInputId = 'unggah-berkas';

function RowAction({ children, danger = false, ...props }) {
    return (
        <button type="button" className={`min-h-8 cursor-pointer text-isi font-medium hover:underline ${danger ? 'text-bahaya' : 'text-aksen-tua'}`} {...props}>
            {children}
        </button>
    );
}

/**
 * Nama berkas dengan tautan ke halamannya; tanpa tautan bila isinya tidak boleh dibuka.
 */
function FileName({ file, className = '' }) {
    return file.url ? (
        <Link href={file.url} className={`tautan font-medium break-all ${className}`}>
            {file.name}
        </Link>
    ) : (
        <span className={`font-medium break-all ${className}`}>{file.name}</span>
    );
}

function ItemUpload({ roomUrl, item, maxSizeMb }) {
    return (
        <Form action={`${roomUrl}/dokumen/${item.id}`} method="post" resetOnSuccess options={{ preserveScroll: true }} className="flex flex-col gap-2 border-t border-garis-dalam pt-4">
            {({ errors, processing, progress }) => (
                <>
                    <div className="flex flex-wrap items-center gap-3">
                        <input
                            type="file"
                            name="file"
                            accept={item.accept}
                            aria-label={`Berkas untuk ${item.name}`}
                            className="min-w-0 max-w-full text-isi file:mr-3 file:h-10 file:cursor-pointer file:rounded-kontrol file:border file:border-garis-kontrol file:bg-permukaan file:px-3.5 file:text-isi file:font-medium hover:file:bg-netral-latar"
                        />
                        <Button type="submit" size="sm" full disabled={processing}>
                            {item.file ? 'Unggah versi baru' : 'Unggah'}
                        </Button>
                        {progress && <span className="text-ket text-teks-3">{progress.percentage}%</span>}
                    </div>
                    <p className="text-ket text-teks-3">
                        Format: {item.formats.join(', ')} · Maksimal {maxSizeMb} MB
                    </p>
                    {errors.file && <Alert>{errors.file}</Alert>}
                </>
            )}
        </Form>
    );
}

/**
 * Daftar dokumen yang diminta dengan status dan tombol unggah masing-masing (US-43).
 */
function RequestedItems({ items, isInFolder, roomUrl, maxSizeMb, onAction }) {
    return (
        <section aria-labelledby="dokumen-diminta" className="flex flex-col gap-4">
            <h2 id="dokumen-diminta" className="text-judul font-semibold">
                Dokumen yang diminta
            </h2>
            <ul className="flex flex-col gap-4">
                {items.map((item) => (
                    <RequestItemCard
                        key={item.id}
                        item={item}
                        meta={isInFolder ? undefined : `Bidang ${item.division}`}
                        aside={item.is_submitted_late && <span className="text-ket text-bahaya">Diunggah terlambat</span>}
                    >
                        {item.file && (
                            <div className="flex flex-wrap items-center gap-2 text-isi">
                                <FileName file={item.file} />
                                <span className="text-teks-2">
                                    v{item.file.version_number} · {item.file.uploader} · {formatDateTime(item.submitted_at)}
                                </span>
                                <ScanStatusBadge value={item.file.scan_status} label={item.file.scan_status_label} />
                            </div>
                        )}
                        <ReviewNotes item={item} />
                        {item.evidence_file && (
                            <p className="text-isi text-teks-2">
                                Disalin ke 04 Bukti Unit:{' '}
                                <Link href={`/berkas/${item.evidence_file.id}`} className="tautan font-medium break-all">
                                    {item.evidence_file.name}
                                </Link>
                            </p>
                        )}
                        {item.evidence_copy_pending && <p className="text-isi text-peringatan">Salinan ke 04 tertunda. Sistem mencoba ulang secara otomatis.</p>}
                        {item.is_locked && <p className="text-isi text-teks-2">Dokumen sudah diterima SPI dan tidak bisa diganti.</p>}
                        {item.can_review && (
                            <Button size="sm" className="self-start" onClick={() => onAction('review', item)}>
                                Periksa
                            </Button>
                        )}
                        {item.can_reopen && (
                            <Button size="sm" variant="secondary" className="self-start" aria-label={`Buka lagi ${item.name}`} onClick={() => onAction('reopen', item)}>
                                Buka lagi
                            </Button>
                        )}
                        {item.can_upload && <ItemUpload roomUrl={roomUrl} item={item} maxSizeMb={maxSizeMb} />}
                    </RequestItemCard>
                ))}
            </ul>
        </section>
    );
}

function FolderRow({ folder, roomUrl, onAction }) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-6 py-3.5 max-md:px-4">
            <Link href={`${roomUrl}/folder/${folder.id}`} className="flex min-w-0 flex-1 items-center gap-2.5 text-isi font-medium text-aksen-tua hover:underline">
                <Ikon name="folder" />
                <span className="min-w-0 break-words">{folder.name}</span>
                {folder.classification === 'rahasia' && <ClassificationBadge value={folder.classification} label={folder.classification_label} />}
            </Link>
            <span className="flex flex-wrap items-center gap-x-4">
                <span className="text-ket text-teks-3">{folder.file_count} berkas</span>
                {folder.can.rename && (
                    <RowAction aria-label={`Ubah nama folder ${folder.name}`} onClick={() => onAction('rename-folder', folder)}>
                        Ubah nama
                    </RowAction>
                )}
                {folder.can.move && (
                    <RowAction aria-label={`Pindahkan folder ${folder.name}`} onClick={() => onAction('move-folder', folder)}>
                        Pindahkan
                    </RowAction>
                )}
                {folder.can.archive && (
                    <RowAction danger aria-label={`Hapus folder ${folder.name}`} onClick={() => onAction('delete-folder', folder)}>
                        Hapus
                    </RowAction>
                )}
            </span>
        </li>
    );
}

function FileRow({ file, onAction }) {
    const { item } = file;

    return (
        <li className="flex flex-col gap-2 px-6 py-3.5 max-md:px-4">
            <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                <div className="flex min-w-0 flex-[1_1_260px] flex-col gap-1">
                    <FileName file={file} className="text-isi" />
                    <span className="text-ket text-teks-3">
                        v{file.version_number} · {formatBytes(file.size)} · {file.uploader} · {formatDateTime(file.uploaded_at)}
                    </span>
                </div>
                <div className="flex flex-wrap items-center gap-1.5">
                    {file.classification === 'rahasia' && <ClassificationBadge value={file.classification} label={file.classification_label} />}
                    <ScanStatusBadge value={file.scan_status} label={file.scan_status_label} />
                    {item && <RequestItemStatusBadge status={item.status} label={item.status_label} />}
                </div>
            </div>
            {item && <ReviewNotes item={item} />}
            <div className="flex flex-wrap gap-x-4 empty:hidden">
                {item?.can_review && (
                    <RowAction aria-label={`Periksa ${file.name}`} onClick={() => onAction('review', item)}>
                        Periksa
                    </RowAction>
                )}
                {item?.can_reopen && (
                    <RowAction aria-label={`Buka lagi ${file.name}`} onClick={() => onAction('reopen', item)}>
                        Buka lagi
                    </RowAction>
                )}
                {file.can.tidy && (
                    <>
                        <RowAction aria-label={`Ubah nama ${file.name}`} onClick={() => onAction('rename-file', file)}>
                            Ubah nama
                        </RowAction>
                        <RowAction aria-label={`Pindahkan ${file.name}`} onClick={() => onAction('move-file', file)}>
                            Pindahkan
                        </RowAction>
                    </>
                )}
                {file.can.delete && (
                    <RowAction danger aria-label={`Hapus ${file.name}`} onClick={() => onAction('delete-file', file)}>
                        Hapus
                    </RowAction>
                )}
            </div>
        </li>
    );
}

function DialogForm({ action, method, submitLabel, danger = false, onDone, children }) {
    return (
        <Form action={action} method={method} options={{ preserveScroll: true }} onSuccess={onDone} className="flex flex-col gap-4">
            {({ errors, processing }) => (
                <>
                    {children}
                    {Object.values(errors).length > 0 && <Alert>{Object.values(errors)[0]}</Alert>}
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" variant={danger ? 'danger-outline' : 'primary'} disabled={processing}>
                            {submitLabel}
                        </Button>
                        <Button variant="secondary" onClick={onDone}>
                            Batal
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

function MoveField({ name, targets }) {
    return (
        <Field label="Folder tujuan">
            <Select name={name} defaultValue="">
                <option value="" disabled>
                    Pilih folder tujuan
                </option>
                {targets.map((target) => (
                    <option key={target.id} value={target.id}>
                        {target.path}
                    </option>
                ))}
            </Select>
        </Field>
    );
}

const stemOf = (name) => name.replace(/\.[^.]+$/, '');

/**
 * Satu dialog untuk semua tindakan folder dan berkas; `dialog` berisi `{ type, target }`.
 */
function ActionDialog({ dialog, folder, room, roomUrl, divisionFolders, reopenRules, maxNoteLength, onDone }) {
    const { type, target } = dialog ?? {};
    const { childrenByParent, ordered } = folderTree(divisionFolders);
    const allTargets = ordered.map((entry) => entry.folder).filter((entry) => entry.id !== folder?.id);
    const folderUrl = (entry) => `${roomUrl}/folder/${entry.id}`;

    const dialogs = {
        'new-folder': () => ({
            title: 'Folder baru',
            body: (
                <DialogForm action={folderUrl(folder)} method="post" submitLabel="Buat folder" onDone={onDone}>
                    <Field label="Nama folder">
                        <Input name="name" maxLength={100} autoFocus />
                    </Field>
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
        'move-folder': () => {
            const excluded = descendantIds(target.id, childrenByParent);

            return {
                title: `Pindahkan folder ${target.name}`,
                body: (
                    <DialogForm action={folderUrl(target)} method="patch" submitLabel="Pindahkan" onDone={onDone}>
                        <MoveField name="parent_id" targets={allTargets.filter((entry) => !excluded.has(entry.id))} />
                    </DialogForm>
                ),
            };
        },
        'delete-folder': () => ({
            title: 'Hapus folder kosong ini?',
            body: (
                <DialogForm action={folderUrl(target)} method="delete" submitLabel="Ya, hapus" danger onDone={onDone}>
                    <p className="text-isi break-words text-teks-2">{target.name}</p>
                </DialogForm>
            ),
        }),
        'rename-file': () => ({
            title: 'Ubah nama berkas',
            body: (
                <DialogForm action={`${roomUrl}/berkas/${target.id}`} method="patch" submitLabel="Simpan" onDone={onDone}>
                    <Field label="Nama berkas" hint="Jenis berkasnya tetap.">
                        <Input name="name" maxLength={240} defaultValue={stemOf(target.name)} autoFocus />
                    </Field>
                </DialogForm>
            ),
        }),
        'move-file': () => ({
            title: 'Pindahkan berkas',
            body: (
                <DialogForm action={`${roomUrl}/berkas/${target.id}`} method="patch" submitLabel="Pindahkan" onDone={onDone}>
                    <p className="text-isi break-all text-teks-2">{target.name}</p>
                    {allTargets.length > 0 ? <MoveField name="folder_id" targets={allTargets} /> : <p className="text-isi text-teks-2">Belum ada folder lain di bidang ini. Buat folder baru dulu.</p>}
                </DialogForm>
            ),
        }),
        'delete-file': () => ({
            title: 'Hapus berkas ini?',
            body: (
                <DialogForm action={`/berkas/${target.id}`} method="delete" submitLabel="Ya, hapus" danger onDone={onDone}>
                    <p className="text-isi break-all text-teks-2">{target.name}</p>
                    <p className="text-ket text-teks-3">Berkas masuk Tempat Sampah dan bisa dipulihkan Kepala SPI.</p>
                </DialogForm>
            ),
        }),
        review: () => ({
            title: `Periksa ${target?.name}`,
            body: <ReviewForm roomUrl={roomUrl} item={target} maxNoteLength={maxNoteLength} onDone={onDone} />,
        }),
        reopen: () => ({
            title: `Buka lagi ${target?.name}`,
            body: <ReopenForm roomUrl={roomUrl} item={target} {...reopenRules} maxNoteLength={maxNoteLength} onDone={onDone} />,
        }),
        complete: () => ({
            title: 'Tandai unit selesai?',
            body: (
                <DialogForm action={`${roomUrl}/selesai`} method="post" submitLabel="Ya, tandai selesai" onDone={onDone}>
                    <p className="text-isi text-teks-2">
                        {room.unit} dianggap sudah memenuhi permintaan ini. Pengingat dan eskalasinya berhenti. Tandai hanya bila unggahannya sudah lengkap.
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

/**
 * H-17 ruang satu unit (US-39 sampai US-44): daftar dokumen yang diminta, folder bidang, lalu isi folder.
 */
export default function Ruang({ batch, room, isUnitView, items, folder, breadcrumb, subfolders, files, divisionFolders, uploadRules, maxNoteLength, today, holidays }) {
    const [dialog, setDialog] = useState(null);
    const roomUrl = `/permintaan-dokumen/${batch.id}/ruang/${room.id}`;
    const openDialog = (type, target = null) => setDialog({ type, target });
    const pickFiles = () => document.getElementById(UploadInputId)?.click();
    const isEmpty = subfolders.length === 0 && files.length === 0;

    const trail = [
        { label: 'Permintaan Dokumen', href: '/permintaan-dokumen' },
        { label: batch.name, href: isUnitView ? undefined : `/permintaan-dokumen/${batch.id}` },
        { label: room.unit, href: folder ? roomUrl : undefined },
        ...breadcrumb.map((entry, index) => ({ label: entry.name, href: index < breadcrumb.length - 1 ? `${roomUrl}/folder/${entry.id}` : undefined })),
    ];

    const createButtons = folder && (
        <>
            {folder.can.createSubfolder && (
                <Button size="sm" variant="secondary" onClick={() => openDialog('new-folder')}>
                    <Ikon name="tambah" />
                    Folder baru
                </Button>
            )}
            {folder.can.upload && (
                <Button size="sm" onClick={pickFiles}>
                    <Ikon name="unggah" />
                    Unggah berkas
                </Button>
            )}
        </>
    );

    return (
        <AppLayout rapat>
            <Head title={`${folder?.name ?? room.unit} · ${batch.name}`} />
            <PageHeader
                breadcrumb={trail}
                title={folder?.name ?? batch.name}
                badge={
                    <Badge tone={room.status === 'selesai' ? 'sukses' : 'netral'} size="md">
                        {room.status_label}
                    </Badge>
                }
                description={
                    <>
                        {room.unit} · Tenggat{' '}
                        <DueDate date={batch.due_date} isPastDue={batch.is_past_due} status={room.status}>
                            {' '}
                            pukul 23.59 WITA
                        </DueDate>
                        {!folder && batch.description && <span className="mt-1 block whitespace-pre-line">{batch.description}</span>}
                    </>
                }
                actions={
                    room.can_complete && (
                        <Button variant="secondary" onClick={() => openDialog('complete')}>
                            Tandai unit selesai
                        </Button>
                    )
                }
            />

            {batch.is_read_only && (
                <Alert tone="netral" role="note" className="text-isi">
                    Permintaan ini sudah ditutup dan hanya bisa dibaca.
                </Alert>
            )}

            {items.length > 0 && (
                <RequestedItems items={items} isInFolder={folder !== null} roomUrl={roomUrl} maxSizeMb={uploadRules.max_size_mb} onAction={openDialog} />
            )}

            <Card>
                <CardHeader title={folder ? 'Isi folder' : 'Folder bidang'} actions={createButtons} />
                {folder?.can.upload && (
                    <div className="px-6 pb-5 max-md:px-4 max-md:pb-4">
                        <Dropzone uploadUrl={`/folder/${folder.id}/berkas`} rules={uploadRules} inputId={UploadInputId} />
                    </div>
                )}
                {isEmpty ? (
                    <div className="border-t border-garis-dalam">
                        <EmptyState inset icon="folder" description={folder?.can.upload ? 'Folder ini masih kosong. Unggah berkas atau buat folder untuk mulai.' : 'Folder ini masih kosong.'}>
                            {createButtons && <div className="mt-2 flex flex-wrap justify-center gap-2 empty:hidden">{createButtons}</div>}
                        </EmptyState>
                    </div>
                ) : (
                    <ul className="divide-y divide-garis-dalam border-t border-garis-dalam">
                        {subfolders.map((subfolder) => (
                            <FolderRow key={`folder-${subfolder.id}`} folder={subfolder} roomUrl={roomUrl} onAction={openDialog} />
                        ))}
                        {files.map((file) => (
                            <FileRow key={file.id} file={file} onAction={openDialog} />
                        ))}
                    </ul>
                )}
            </Card>

            <ActionDialog
                dialog={dialog}
                folder={folder}
                room={room}
                roomUrl={roomUrl}
                divisionFolders={divisionFolders}
                reopenRules={{ needsDueDate: batch.is_past_due, today, holidays }}
                maxNoteLength={maxNoteLength}
                onDone={() => setDialog(null)}
            />
        </AppLayout>
    );
}
