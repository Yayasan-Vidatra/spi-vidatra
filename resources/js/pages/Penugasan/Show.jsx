import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import AssignmentDocuments, { pickFiles, trailOf } from '../../components/AssignmentDocuments';
import Badge from '../../components/Badge';
import { initialsOf } from '../../components/BilahAtas';
import Button, { buttonClass } from '../../components/Button';
import Card, { CardHeader } from '../../components/Card';
import ClassificationBadge from '../../components/ClassificationBadge';
import EmptyState from '../../components/EmptyState';
import Field, { Checkbox, Select, Textarea } from '../../components/Field';
import { formatDate } from '../../components/fileFormat';
import FollowUpPanel from '../../components/FollowUpPanel';
import Ikon from '../../components/Ikon';
import Modal from '../../components/Modal';
import PageHeader from '../../components/PageHeader';
import { UnitBadge } from '../../components/Penanda';
import RequestBatchTable from '../../components/RequestBatchTable';
import Tabs from '../../components/Tabs';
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

/**
 * H-05 Ruang Penugasan dengan empat tab (US-54) dan tab Laporan yang membuka H-19. Judul halaman mengikuti folder yang dibuka.
 * Penerima share hanya melihat folder yang dibagikan, tanpa tab.
 */
export default function Show({
    tab,
    assignment,
    folders,
    requestsFolderId,
    requests,
    requestCount,
    selectedFolder,
    uploadRules,
    archivedFolders,
    members,
    availableAuditors,
    followUps,
    followUpTypes,
    can,
}) {
    const [dialog, setDialog] = useState(null);
    const isClosed = assignment.status === 'ditutup';
    const url = `/penugasan/${assignment.id}`;
    const folderUrl = (folder) => `${url}?folder=${folder.id}`;
    const tabs = [
        { key: 'dokumen', label: 'Dokumen', href: url },
        { key: 'permintaan', label: 'Permintaan', href: `${url}?tab=permintaan` },
        { key: 'tim', label: 'Tim', href: `${url}?tab=tim` },
        { key: 'tindak-lanjut', label: 'Tindak Lanjut', href: `${url}?tab=tindak-lanjut` },
        { key: 'laporan', label: 'Laporan', href: `${url}/laporan` },
    ];
    const requestUrl = `/permintaan-dokumen/buat?penugasan=${assignment.id}`;
    const createRequest = can.createRequest && (
        <Link href={requestUrl} className={buttonClass({ size: 'sm' })}>
            <Ikon name="tambah" />
            Buat permintaan
        </Link>
    );

    const folder = tab === 'dokumen' && selectedFolder ? folders.find((entry) => entry.id === selectedFolder.id) : null;
    const trail = folder ? trailOf(folder, folders) : [];
    const isRequestsFolder = folder !== null && folder.id === requestsFolderId;
    const linkUrl = folder && selectedFolder.can.link ? `${url}/folder/${folder.id}/tautkan` : null;
    const newActions = [
        folder && selectedFolder.can.upload && { label: 'Unggah berkas', icon: 'unggah', onClick: pickFiles },
        folder?.can.createSubfolder && { label: 'Folder baru', icon: 'folder', onClick: () => setDialog({ type: 'new-folder', target: null }) },
        linkUrl && { label: 'Ambil dokumen unit', icon: 'tautan', href: linkUrl },
        can.createRequest && { label: 'Minta dokumen', icon: 'masuk', href: requestUrl },
    ];
    const tree = {
        title: assignment.title ?? assignment.code,
        unit: assignment.unit,
        href: url,
        items: folders.filter((entry) => entry.parent_id === null).map((entry) => ({ id: entry.id, label: entry.name, href: folderUrl(entry), isActive: trail[0]?.id === entry.id })),
    };

    return (
        <AppLayout rapat newActions={newActions} tree={tree}>
            <Head title={folder ? `${folder.name} · ${assignment.code}` : assignment.code} />
            <PageHeader
                breadcrumb={[
                    { label: 'Penugasan', href: isClosed ? '/penugasan?tab=arsip' : '/penugasan' },
                    { label: assignment.code, href: folder ? url : undefined },
                    ...trail.slice(0, -1).map((entry) => ({ label: entry.name, href: folderUrl(entry) })),
                ]}
                title={folder ? folder.name : (assignment.title ?? assignment.code)}
                badge={
                    folder ? (
                        <ClassificationBadge value={folder.classification} label={folder.classification_label} />
                    ) : (
                        <Badge tone={isClosed ? 'netral' : 'sukses'} size="md">
                            {assignment.status_label}
                        </Badge>
                    )
                }
                description={
                    <span className="flex items-start gap-2">
                        <UnitBadge unit={assignment.unit} hias={!folder} />
                        {folder ? (
                            <span className="min-w-0">
                                {[folder.description, selectedFolder.is_locked && 'Terkunci, baca saja'].filter(Boolean).join(' · ')}
                            </span>
                        ) : (
                            <span className="min-w-0">
                                {assignment.unit} · Mulai {formatDate(assignment.start_date)}
                                {assignment.end_date && ` · Selesai ${formatDate(assignment.end_date)}`}
                                {assignment.team_lead && ` · Ketua tim: ${assignment.team_lead}`}
                            </span>
                        )}
                    </span>
                }
                // key: pasang ulang saat status berubah agar konfirmasi tutup tidak tersisa setelah tutup atau buka kembali.
                actions={
                    folder ? (
                        <>
                            {isRequestsFolder && createRequest}
                            {linkUrl && (
                                <Link href={linkUrl} className={buttonClass({ variant: 'tint' })}>
                                    <Ikon name="tautan" />
                                    Ambil dokumen unit
                                </Link>
                            )}
                            {selectedFolder.can.upload && (
                                <Button variant={isRequestsFolder ? 'secondary' : 'primary'} onClick={pickFiles}>
                                    <Ikon name="unggah" />
                                    Unggah
                                </Button>
                            )}
                        </>
                    ) : (
                        <ClosureControls key={assignment.status} assignment={assignment} can={can} />
                    )
                }
            />

            {isClosed && (
                <Alert tone="netral" className="text-isi">
                    Ditutup {formatDate(assignment.closed_at)}. Semua folder baca saja; Kepala SPI bisa mengajukan buka kembali yang disetujui Dewan Pengawas.
                </Alert>
            )}

            {can.viewDetails ? (
                <Tabs variant="garis" label="Bagian penugasan" items={tabs} active={tab} />
            ) : (
                <p className="text-isi text-teks-2">Anda melihat folder yang dibagikan kepada Anda di penugasan ini.</p>
            )}

            {tab === 'dokumen' && (
                <AssignmentDocuments
                    assignment={assignment}
                    folders={folders}
                    folder={selectedFolder}
                    requestsFolderId={requestsFolderId}
                    requests={requests}
                    requestCount={requestCount}
                    archivedFolders={archivedFolders}
                    uploadRules={uploadRules}
                    createRequest={createRequest}
                    dialog={dialog}
                    onDialog={setDialog}
                />
            )}

            {tab === 'permintaan' && (
                <Card>
                    <CardHeader title="Permintaan terkait" actions={createRequest} />
                    {requests.length === 0 ? (
                        <div className="border-t border-garis-dalam">
                            <EmptyState inset icon="dokumen" description="Belum ada permintaan dokumen untuk penugasan ini. Buat permintaan untuk meminta dokumen dari unit.">
                                {createRequest && <div className="mt-2">{createRequest}</div>}
                            </EmptyState>
                        </div>
                    ) : (
                        <RequestBatchTable batches={requests} showAssignment={false} topBorder />
                    )}
                </Card>
            )}

            {tab === 'tim' && <MemberPanel assignment={assignment} members={members} availableAuditors={availableAuditors} canManage={can.manageMembers} />}

            {tab === 'tindak-lanjut' && <FollowUpPanel assignmentId={assignment.id} followUps={followUps} types={followUpTypes} canManage={can.manageFollowUps} />}
        </AppLayout>
    );
}
