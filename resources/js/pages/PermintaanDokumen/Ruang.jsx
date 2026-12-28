import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import { RowMenu } from '../../components/ActionMenu';
import Badge from '../../components/Badge';
import Button, { buttonClass } from '../../components/Button';
import Card from '../../components/Card';
import ClassificationBadge from '../../components/ClassificationBadge';
import DueDate from '../../components/DueDate';
import Dropzone from '../../components/Dropzone';
import EmptyState from '../../components/EmptyState';
import Field, { Input } from '../../components/Field';
import { formatBytes, formatDateTime, formatDay } from '../../components/fileFormat';
import { ContentList, ContentRow, DialogForm, FileName, FolderRow, MoveField } from '../../components/FolderContents';
import { descendantIds, folderTree } from '../../components/folderTree';
import Ikon from '../../components/Ikon';
import ItemUpload from '../../components/ItemUpload';
import Modal from '../../components/Modal';
import PageHeader from '../../components/PageHeader';
import { FileTile, UnitBadge } from '../../components/Penanda';
import RequestItemStatusBadge from '../../components/RequestItemStatusBadge';
import RequestProgress from '../../components/RequestProgress';
import { ReopenForm, ReviewForm, ReviewNotes } from '../../components/RequestReview';
import ScanStatusBadge from '../../components/ScanStatusBadge';
import AppLayout from '../../layouts/AppLayout';

const UploadInputId = 'unggah-berkas';

const unitOrder = ['perlu_perbaikan', 'menunggu', 'diunggah', 'diterima'];

/**
 * Warna kartu dokumen di sisi unit, supaya yang masih harus dikerjakan langsung terlihat.
 */
const unitCardClass = (item) => {
    if (item.status === 'perlu_perbaikan') {
        return 'bg-peringatan-latar [&_[role=note]]:bg-permukaan';
    }

    if (item.status === 'menunggu') {
        return item.is_overdue ? 'bg-bahaya-latar' : 'border-2 border-dashed border-garis-putus';
    }

    return 'border border-garis';
};

/**
 * Satu dokumen yang diminta dengan status, catatan, dan tindakannya (US-43, US-44). Memeriksa dan membuka lagi berlangsung
 * di tempat, di bawah dokumennya.
 */
function RequestedItem({ item, meta, isUnitView, roomUrl, maxSizeMb, maxNoteLength, isReviewing, onAction, onReviewed }) {
    const isPending = item.can_upload && item.status !== 'diunggah';

    return (
        <li className={isUnitView ? `flex flex-col gap-3.5 rounded-kartu p-5 max-md:p-4 ${unitCardClass(item)}` : 'flex flex-col gap-3.5 px-5 py-4 max-md:px-4'}>
            <div className="flex flex-wrap items-center gap-x-3.5 gap-y-3">
                {item.file ? (
                    <FileTile name={item.file.name} />
                ) : (
                    <span aria-hidden="true" className="flex h-[42px] w-[38px] shrink-0 items-center justify-center rounded-lembar border-2 border-dashed border-garis-putus text-teks-redup">
                        <Ikon name="dokumen" size={18} />
                    </span>
                )}
                <div className="flex min-w-0 flex-[1_1_200px] flex-col gap-0.5">
                    <h3 className="text-isi-besar font-bold break-words">{item.name}</h3>
                    {item.description && <p className="text-isi leading-normal text-teks-2">{item.description}</p>}
                    <p className="text-ket text-teks-3">
                        {[meta, item.file && `versi ${item.file.version_number} dari ${item.file.uploader}, ${formatDateTime(item.submitted_at)}`].filter(Boolean).join(' · ')}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {item.is_submitted_late && <span className="text-ket font-medium text-bahaya">Diunggah terlambat</span>}
                    {item.file && item.file.scan_status !== 'bersih' && <ScanStatusBadge value={item.file.scan_status} label={item.file.scan_status_label} />}
                    <RequestItemStatusBadge status={item.status} label={item.status_label} isOverdue={item.is_overdue} />
                    {item.file?.url && (
                        <Link href={item.file.url} aria-label={`Buka ${item.file.name}`} className={buttonClass({ variant: 'secondary', size: 'sm' })}>
                            Buka
                        </Link>
                    )}
                    {item.can_reopen && (
                        <Button size="sm" variant="secondary" aria-label={`Buka lagi ${item.name}`} onClick={() => onAction('reopen', item)}>
                            Buka lagi
                        </Button>
                    )}
                    {item.can_review && !isReviewing && (
                        <Button size="sm" aria-label={`Periksa ${item.name}`} onClick={() => onAction('review', item)}>
                            Periksa
                        </Button>
                    )}
                </div>
            </div>
            <ReviewNotes item={item} />
            {item.evidence_link && (
                <p className="text-ket text-teks-2">
                    Dipakai di{' '}
                    <Link href={item.evidence_link.url} className="tautan font-semibold break-words">
                        {item.evidence_link.folder}
                    </Link>{' '}
                    (versi {item.evidence_link.version_number}).
                </p>
            )}
            {item.evidence_file && (
                <p className="text-ket text-teks-2">
                    Salinan lama di folder bukti:{' '}
                    <Link href={`/berkas/${item.evidence_file.id}`} className="tautan font-semibold break-all">
                        {item.evidence_file.name}
                    </Link>
                </p>
            )}
            {item.evidence_link_pending && <p className="text-ket text-peringatan">Penambahan ke 04 Bukti Unit tertunda. Sistem mencoba lagi secara otomatis.</p>}
            {item.is_locked && isUnitView && <p className="text-ket text-teks-2">Dokumen sudah diterima SPI dan tidak bisa diganti.</p>}
            {item.can_upload &&
                (isPending ? (
                    <ItemUpload url={`${roomUrl}/dokumen/${item.id}`} item={item} maxSizeMb={maxSizeMb} />
                ) : (
                    <details className="text-isi">
                        <summary className="tautan w-fit cursor-pointer py-1 font-semibold">Ganti dengan versi baru</summary>
                        <div className="pt-3">
                            <ItemUpload url={`${roomUrl}/dokumen/${item.id}`} item={item} maxSizeMb={maxSizeMb} />
                        </div>
                    </details>
                ))}
            {isReviewing && item.can_review && <ReviewForm roomUrl={roomUrl} item={item} maxNoteLength={maxNoteLength} onDone={onReviewed} />}
        </li>
    );
}

function FileRow({ file, onAction }) {
    const { item } = file;

    return (
        <ContentRow
            icon={<FileTile name={file.name} />}
            title={<FileName file={file} className="text-isi-besar" />}
            meta={`v${file.version_number} · ${formatBytes(file.size)}`}
            badges={
                <>
                    {file.classification === 'rahasia' && <ClassificationBadge value={file.classification} label={file.classification_label} />}
                    {file.scan_status !== 'bersih' && <ScanStatusBadge value={file.scan_status} label={file.scan_status_label} />}
                    {item && <RequestItemStatusBadge status={item.status} label={item.status_label} />}
                </>
            }
            source={file.uploader}
            date={formatDay(file.uploaded_at)}
            menu={
                <RowMenu
                    name={file.name}
                    actions={[
                        item?.can_review && { label: 'Periksa', icon: 'centang', onClick: () => onAction('review-file', item) },
                        item?.can_reopen && { label: 'Buka lagi', onClick: () => onAction('reopen', item) },
                        file.can.tidy && { label: 'Ubah nama', onClick: () => onAction('rename-file', file) },
                        file.can.tidy && { label: 'Pindahkan', icon: 'folder', onClick: () => onAction('move-file', file) },
                        file.can.delete && { label: 'Hapus', icon: 'sampah', danger: true, onClick: () => onAction('delete-file', file) },
                    ]}
                />
            }
        >
            {item && <ReviewNotes item={item} />}
        </ContentRow>
    );
}

/**
 * Unit lain di permintaan yang sama (≥1024px), supaya auditor berpindah unit tanpa kembali.
 */
function RoomRail({ rooms, activeId }) {
    return (
        <nav aria-label="Unit di permintaan ini" className="flex w-[280px] shrink-0 flex-col gap-3 max-lg:hidden">
            {rooms.map((room) => {
                const isCurrent = room.id === activeId;
                const body = (
                    <>
                        <span className="flex items-center gap-3">
                            <UnitBadge unit={room.unit} besar hias />
                            <span className="flex min-w-0 flex-col">
                                <span className="text-isi-besar font-bold break-words">{room.unit}</span>
                                <span className="text-ket text-teks-3">{room.status_label}</span>
                            </span>
                        </span>
                        <RequestProgress progress={room.progress} />
                    </>
                );
                const className = `flex flex-col gap-3 rounded-kartu border-2 p-4 text-teks ${isCurrent ? 'border-aksen bg-permukaan-redup' : 'border-garis'}`;

                return room.url ? (
                    <Link key={room.id} href={room.url} aria-current={isCurrent ? 'page' : undefined} className={`${className} ${isCurrent ? '' : 'hover:border-garis-putus hover:bg-permukaan-redup'}`}>
                        {body}
                    </Link>
                ) : (
                    <div key={room.id} className={className}>
                        {body}
                        <span className="text-ket text-teks-3">Isinya Rahasia.</span>
                    </div>
                );
            })}
        </nav>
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
        'review-file': () => ({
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
 * H-17 ruang satu unit (US-39 sampai US-44): dokumen yang diminta, folder bidang, lalu isi folder. Tim SPI juga melihat daftar
 * unit di permintaan yang sama.
 */
export default function Ruang({ batch, room, rooms = [], isUnitView, items, folder, breadcrumb, subfolders, files, divisionFolders, uploadRules, maxNoteLength, today, holidays }) {
    const [dialog, setDialog] = useState(null);
    const [reviewedId, setReviewedId] = useState(null);
    const roomUrl = `/permintaan-dokumen/${batch.id}/ruang/${room.id}`;
    const openDialog = (type, target = null) => setDialog({ type, target });
    const closeReview = () => setReviewedId(null);
    const onItemAction = (type, item) => (type === 'review' ? setReviewedId(item.id) : openDialog(type, item));
    const pickFiles = () => document.getElementById(UploadInputId)?.click();
    const isEmpty = subfolders.length === 0 && files.length === 0;
    const acceptedCount = items.filter((item) => item.status === 'diterima').length;

    const trail = [
        { label: 'Permintaan Dokumen', href: '/permintaan-dokumen' },
        { label: batch.name, href: isUnitView ? (folder ? roomUrl : undefined) : `/permintaan-dokumen/${batch.id}` },
        ...(isUnitView ? [] : [{ label: room.unit, href: folder ? roomUrl : undefined }]),
        ...breadcrumb.slice(0, -1).map((entry) => ({ label: entry.name, href: `${roomUrl}/folder/${entry.id}` })),
    ];
    const newActions = [
        folder?.can.upload && { label: 'Unggah berkas', icon: 'unggah', onClick: pickFiles },
        folder?.can.createSubfolder && { label: 'Folder baru', icon: 'folder', onClick: () => openDialog('new-folder') },
    ];
    // Unit melihat yang masih harus dikerjakan lebih dulu; tim SPI memakai urutan permintaannya.
    const orderedItems = isUnitView ? [...items].sort((first, second) => unitOrder.indexOf(first.status) - unitOrder.indexOf(second.status)) : items;
    const itemList = orderedItems.map((item) => (
        <RequestedItem
            key={item.id}
            item={item}
            meta={folder ? undefined : `Bidang ${item.division}`}
            isUnitView={isUnitView}
            roomUrl={roomUrl}
            maxSizeMb={uploadRules.max_size_mb}
            maxNoteLength={maxNoteLength}
            isReviewing={reviewedId === item.id}
            onAction={onItemAction}
            onReviewed={closeReview}
        />
    ));

    return (
        <AppLayout rapat newActions={newActions}>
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
                        <span className="flex items-start gap-2">
                            <UnitBadge unit={room.unit} hias />
                            <span className="min-w-0">
                                {room.unit} · Tenggat{' '}
                                <DueDate date={batch.due_date} isPastDue={batch.is_past_due} status={room.status}>
                                    {' '}
                                    pukul 23.59 WITA
                                </DueDate>
                            </span>
                        </span>
                        {!folder && batch.description && <span className="mt-1 block whitespace-pre-line">{batch.description}</span>}
                    </>
                }
                actions={
                    (room.can_complete || folder?.can.upload) && (
                        <>
                            {folder?.can.upload && (
                                <Button onClick={pickFiles}>
                                    <Ikon name="unggah" />
                                    Unggah
                                </Button>
                            )}
                            {room.can_complete && (
                                <Button variant="secondary" onClick={() => openDialog('complete')}>
                                    Tandai unit selesai
                                </Button>
                            )}
                        </>
                    )
                }
            />

            {batch.is_read_only && (
                <Alert tone="netral" role="note" className="text-isi">
                    Permintaan ini sudah ditutup dan hanya bisa dibaca.
                </Alert>
            )}

            <div className="flex items-start gap-6">
                {rooms.length > 1 && <RoomRail rooms={rooms} activeId={room.id} />}

                <div className="flex min-w-0 flex-1 flex-col gap-7">
                    {items.length > 0 && (
                        <section aria-labelledby="dokumen-diminta" className="flex flex-col gap-3">
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                <h2 id="dokumen-diminta" className="text-judul font-bold">
                                    Dokumen yang diminta
                                </h2>
                                <span className="text-isi text-teks-2">
                                    {acceptedCount} dari {items.length} diterima
                                </span>
                            </div>
                            {isUnitView ? (
                                <ul className="flex flex-col gap-4">{itemList}</ul>
                            ) : (
                                <Card as="ul" className="divide-y divide-garis-dalam">
                                    {itemList}
                                </Card>
                            )}
                        </section>
                    )}

                    <section aria-labelledby="isi-folder" className="flex flex-col gap-3">
                        <h2 id="isi-folder" className="text-judul font-bold">
                            {folder ? 'Isi folder' : isUnitView ? 'Kirim berkas lain' : 'Folder bidang'}
                        </h2>
                        {!folder && isUnitView && <p className="-mt-2 text-isi text-teks-2">Buka folder bidang untuk menambah berkas di luar daftar.</p>}
                        {isEmpty ? (
                            <EmptyState inset icon="folder" description={folder?.can.upload ? 'Folder ini masih kosong. Unggah berkas atau buat folder untuk mulai.' : 'Folder ini masih kosong.'} />
                        ) : (
                            <ContentList sourceLabel={folder ? 'Dari' : 'Isi'} dateLabel={folder ? 'Diunggah' : ''}>
                                {subfolders.map((subfolder) => (
                                    <FolderRow
                                        key={`folder-${subfolder.id}`}
                                        folder={subfolder}
                                        href={`${roomUrl}/folder/${subfolder.id}`}
                                        count={`${subfolder.file_count} berkas`}
                                        actions={[
                                            subfolder.can.rename && { label: 'Ubah nama', onClick: () => openDialog('rename-folder', subfolder) },
                                            subfolder.can.move && { label: 'Pindahkan', icon: 'folder', onClick: () => openDialog('move-folder', subfolder) },
                                            subfolder.can.archive && { label: 'Hapus', icon: 'sampah', danger: true, onClick: () => openDialog('delete-folder', subfolder) },
                                        ]}
                                    />
                                ))}
                                {files.map((file) => (
                                    <FileRow key={file.id} file={file} onAction={openDialog} />
                                ))}
                            </ContentList>
                        )}
                        {folder?.can.upload && <Dropzone uploadUrl={`/folder/${folder.id}/berkas`} rules={uploadRules} inputId={UploadInputId} />}
                    </section>
                </div>
            </div>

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
