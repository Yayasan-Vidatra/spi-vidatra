import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import Badge from '../../components/Badge';
import { initialsOf } from '../../components/BilahAtas';
import Button, { buttonClass } from '../../components/Button';
import Card, { CardHeader } from '../../components/Card';
import ClassificationBadge from '../../components/ClassificationBadge';
import Field, { Checkbox, Select, Textarea } from '../../components/Field';
import { folderTree, useFolderActions } from '../../components/FolderActions';
import FolderFiles from '../../components/FolderFiles';
import { formatDate } from '../../components/fileFormat';
import FolderNav from '../../components/FolderNav';
import FollowUpPanel from '../../components/FollowUpPanel';
import Modal from '../../components/Modal';
import PageHeader from '../../components/PageHeader';
import AppLayout from '../../layouts/AppLayout';

function ClosureControls({ assignment, can }) {
    const [isConfirming, setIsConfirming] = useState(false);
    const close = () => setIsConfirming(false);

    if (can.reopen) {
        if (assignment.reopen_request_pending) {
            return <p className="self-center text-isi text-teks-2">Pengajuan buka kembali menunggu persetujuan Dewan Pengawas.</p>;
        }

        return (
            <>
                <Button variant="secondary" full onClick={() => setIsConfirming(true)}>
                    Ajukan buka kembali
                </Button>
                <Modal open={isConfirming} onClose={close} title="Ajukan buka kembali">
                    <Form action={`/penugasan/${assignment.id}/penutupan`} method="delete" className="flex flex-col gap-4" onSuccess={close}>
                        {({ processing, errors }) => (
                            <>
                                <Field label="Alasan membuka kembali (wajib, dikirim ke Dewan Pengawas untuk disetujui dengan kode 2FA)" error={errors.reason}>
                                    <Textarea name="reason" rows={3} maxLength={500} />
                                </Field>
                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" disabled={processing}>
                                        Kirim pengajuan
                                    </Button>
                                    <Button variant="secondary" onClick={close}>
                                        Batal
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </Modal>
            </>
        );
    }

    if (!can.close) {
        return null;
    }

    return (
        <>
            <Button variant="danger-outline" full onClick={() => setIsConfirming(true)}>
                Tutup penugasan
            </Button>
            <Modal open={isConfirming} onClose={close} title="Tutup penugasan">
                <p className="text-isi leading-normal text-teks-2">Pastikan laporan final sudah ada di folder Laporan. Semua folder akan menjadi baca saja.</p>
                <Form action={`/penugasan/${assignment.id}/penutupan`} method="post" className="flex flex-wrap gap-2" onSuccess={close}>
                    {({ processing }) => (
                        <>
                            <Button type="submit" variant="danger-outline" disabled={processing}>
                                Ya, tutup
                            </Button>
                            <Button variant="secondary" onClick={close}>
                                Batal
                            </Button>
                        </>
                    )}
                </Form>
            </Modal>
        </>
    );
}

function MemberPanel({ assignment, members, availableAuditors, canManage }) {
    const memberUrl = (member) => `/penugasan/${assignment.id}/auditor/${member.id}`;

    return (
        <Card padded>
            <CardHeader inset title="Auditor" />
            {members.length === 0 ? (
                <p className="text-isi text-teks-3">Belum ada auditor yang ditunjuk.</p>
            ) : (
                <ul className="flex flex-col gap-4">
                    {members.map((member) => (
                        <li key={member.id} className="flex gap-3 text-isi">
                            <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-aksen-tint text-ket font-semibold text-aksen-tua">{initialsOf(member.name)}</span>
                            <span className="flex min-w-0 flex-col gap-0.5">
                                <span className="font-medium break-words">
                                    {member.name}
                                    {member.is_team_lead && <span className="font-normal text-teks-3"> · Ketua tim</span>}
                                </span>
                                <span className="text-ket break-all text-teks-3">{member.email}</span>
                                <span className="text-ket text-teks-2">{member.can_access_confidential ? 'Boleh melihat folder Rahasia' : 'Tanpa akses Rahasia'}</span>
                                {canManage && (
                                    <span className="flex flex-wrap gap-x-4">
                                        <Form action={memberUrl(member)} method="patch">
                                            {({ processing }) => (
                                                <>
                                                    <input type="hidden" name="can_access_confidential" value={member.can_access_confidential ? '0' : '1'} />
                                                    <button type="submit" disabled={processing} className="tautan min-h-8 cursor-pointer text-ket font-medium">
                                                        {member.can_access_confidential ? 'Cabut akses Rahasia' : 'Beri akses Rahasia'}
                                                    </button>
                                                </>
                                            )}
                                        </Form>
                                        <Form action={memberUrl(member)} method="delete">
                                            {({ processing }) => (
                                                <button type="submit" disabled={processing} className="min-h-8 cursor-pointer text-ket font-medium text-bahaya hover:underline">
                                                    Cabut dari penugasan
                                                </button>
                                            )}
                                        </Form>
                                    </span>
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            )}

            {canManage && availableAuditors.length > 0 && (
                <Form action={`/penugasan/${assignment.id}/auditor`} method="post" className="flex flex-col gap-3 border-t border-garis-dalam pt-4" resetOnSuccess>
                    {({ errors, processing }) => (
                        <>
                            <Field label="Tunjuk auditor" error={errors.user_id}>
                                <Select name="user_id" defaultValue="">
                                    <option value="" disabled>
                                        Pilih Auditor SPI
                                    </option>
                                    {availableAuditors.map((auditor) => (
                                        <option key={auditor.id} value={auditor.id}>
                                            {auditor.name}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Checkbox name="can_access_confidential" value="1" label="Boleh melihat folder Rahasia" />
                            <Button type="submit" size="sm" className="self-start" disabled={processing}>
                                Tunjuk
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </Card>
    );
}

export default function Show({ assignment, folders, requestsFolderId, selectedFolder, uploadRules, archivedFolders, members, availableAuditors, followUps, followUpTypes, can }) {
    const isClosed = assignment.status === 'ditutup';
    const { childrenByParent, ordered } = folderTree(folders);
    const selectedTreeFolder = ordered.find((entry) => entry.folder.id === selectedFolder?.id)?.folder ?? null;
    const folderActions = useFolderActions({ folder: selectedTreeFolder, assignmentId: assignment.id, ordered, childrenByParent });
    const navItems = ordered.map(({ folder, depth }) => ({
        id: folder.id,
        label: folder.name,
        href: `/penugasan/${assignment.id}?folder=${folder.id}`,
        depth,
        aside: folder.classification === 'rahasia' ? <span className="text-bahaya">{folder.classification_label}</span> : folder.is_locked ? <span className="text-teks-3">Terkunci</span> : null,
        asideText: folder.classification === 'rahasia' ? folder.classification_label : folder.is_locked ? 'Terkunci' : null,
    }));

    return (
        <AppLayout rapat>
            <Head title={assignment.code} />
            <PageHeader
                breadcrumb={[{ label: 'Penugasan', href: isClosed ? '/penugasan?tab=arsip' : '/penugasan' }, { label: assignment.code }]}
                title={assignment.code}
                badge={
                    <Badge tone={isClosed ? 'netral' : 'sukses'} size="md">
                        {assignment.status_label}
                    </Badge>
                }
                description={
                    <>
                        {assignment.unit} · Mulai {formatDate(assignment.start_date)}
                        {assignment.end_date && ` · Selesai ${formatDate(assignment.end_date)}`}
                        {assignment.team_lead && ` · Ketua tim: ${assignment.team_lead}`}
                    </>
                }
                actions={
                    <>
                        {can.viewDetails && (
                            <Link href={`/permintaan-dokumen?penugasan=${assignment.id}`} className={buttonClass({ full: true })}>
                                Permintaan dokumen
                            </Link>
                        )}
                        {/* key: pasang ulang saat status berubah agar konfirmasi tutup tidak tersisa setelah tutup atau buka kembali. */}
                        <ClosureControls key={assignment.status} assignment={assignment} can={can} />
                    </>
                }
            />

            {isClosed && (
                <Alert tone="netral" className="text-isi">
                    Ditutup {formatDate(assignment.closed_at)}. Semua folder baca saja; Kepala SPI bisa mengajukan buka kembali yang disetujui Dewan Pengawas.
                </Alert>
            )}

            <div className="flex flex-wrap items-start gap-6">
                <FolderNav items={navItems} activeId={selectedFolder?.id} visit={{ only: ['selectedFolder'], preserveScroll: true, preserveState: true }} />

                <div className="flex min-w-0 flex-[999_1_560px] flex-col gap-6">
                    <FolderFiles
                        folder={selectedFolder}
                        uploadRules={uploadRules}
                        badge={selectedTreeFolder && <ClassificationBadge value={selectedTreeFolder.classification} label={selectedTreeFolder.classification_label} />}
                        actions={folderActions.buttons}
                        panel={
                            <>
                                {folderActions.panel}
                                {selectedFolder && selectedFolder.id === requestsFolderId && (
                                    <Alert tone="info" role="note" className="text-isi">
                                        Dokumen yang diminta dari unit ada di{' '}
                                        <Link href={`/permintaan-dokumen?penugasan=${assignment.id}`} className="tautan font-medium">
                                            Permintaan Dokumen penugasan ini
                                        </Link>
                                        .
                                    </Alert>
                                )}
                            </>
                        }
                    />

                    {archivedFolders.length > 0 && (
                        <details className="rounded-kartu border border-garis bg-permukaan px-6 text-isi text-teks-2 max-md:px-4">
                            <summary className="flex min-h-kontrol cursor-pointer items-center font-medium text-teks">Folder diarsipkan ({archivedFolders.length})</summary>
                            <ul className="flex list-disc flex-col gap-1 pb-4 pl-5">
                                {archivedFolders.map((folder) => (
                                    <li key={folder.id}>
                                        {folder.name} · diarsipkan {formatDate(folder.archived_at)}
                                    </li>
                                ))}
                            </ul>
                        </details>
                    )}

                    {can.viewDetails ? (
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(280px,1fr))] items-start gap-6">
                            <FollowUpPanel assignmentId={assignment.id} followUps={followUps} types={followUpTypes} canManage={can.manageFollowUps} />
                            <MemberPanel assignment={assignment} members={members} availableAuditors={availableAuditors} canManage={can.manageMembers} />
                        </div>
                    ) : (
                        <p className="text-isi text-teks-2">Anda melihat folder yang dibagikan kepada Anda di penugasan ini.</p>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
