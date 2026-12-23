import { Form } from '@inertiajs/react';
import { useState } from 'react';
import Alert from './Alert';
import Button from './Button';
import { FormPanel } from './Card';
import Field, { Input, Select } from './Field';
import Modal from './Modal';

const labelNames = { umum: 'Umum', internal: 'Internal', rahasia: 'Rahasia' };

export function descendantIds(folderId, childrenByParent) {
    const ids = new Set([folderId]);
    const stack = [folderId];

    while (stack.length > 0) {
        for (const child of childrenByParent.get(stack.pop()) ?? []) {
            ids.add(child.id);
            stack.push(child.id);
        }
    }

    return ids;
}

/**
 * Pohon folder penugasan: anak per induk, jalur lengkap tiap folder, dan urutan tampil (induk lalu anak) dengan kedalaman.
 */
export function folderTree(folders) {
    const byId = new Map(folders.map((folder) => [folder.id, folder]));
    const childrenByParent = new Map();

    for (const folder of folders) {
        // Folder yang induknya tidak terlihat oleh pengguna tidak dikirim server, jadi tidak ada yatim.
        const parentKey = folder.parent_id !== null && byId.has(folder.parent_id) ? folder.parent_id : null;
        childrenByParent.set(parentKey, [...(childrenByParent.get(parentKey) ?? []), folder]);
    }

    const pathOf = (folder) => {
        const names = [];

        for (let current = folder; current; current = byId.get(current.parent_id)) {
            names.unshift(current.name);
        }

        return names.join(' / ');
    };

    const ordered = [];
    const visit = (parentKey, depth) => {
        for (const folder of childrenByParent.get(parentKey) ?? []) {
            ordered.push({ folder: { ...folder, path: pathOf(folder) }, depth });
            visit(folder.id, depth + 1);
        }
    };
    visit(null, 0);

    return { childrenByParent, ordered };
}

function ErrorText({ errors }) {
    const messages = Object.values(errors);

    return messages.length > 0 ? <Alert>{messages[0]}</Alert> : null;
}

function PanelForm({ action, method, submitLabel, onDone, children }) {
    return (
        <Form action={action} method={method} onSuccess={onDone}>
            {({ errors, processing }) => (
                <FormPanel>
                    {children}
                    <ErrorText errors={errors} />
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" size="sm" disabled={processing}>
                            {submitLabel}
                        </Button>
                        <Button size="sm" variant="secondary" onClick={onDone}>
                            Batal
                        </Button>
                    </div>
                </FormPanel>
            )}
        </Form>
    );
}

/**
 * Aksi folder terpilih (subfolder baru, ubah nama, pindahkan, ubah label, arsipkan). Mengembalikan tombol untuk kepala
 * kartu folder dan panel formulir di bawahnya; arsipkan dikonfirmasi lewat Modal.
 */
export function useFolderActions({ folder, assignmentId, ordered, childrenByParent }) {
    // Panel disimpan bersama id folder agar panel yang terbuka tidak ikut pindah ke folder lain.
    const [openPanel, setOpenPanel] = useState(null);
    const [isConfirmingArchive, setIsConfirmingArchive] = useState(false);

    if (!folder) {
        return { buttons: null, panel: null };
    }

    const panel = openPanel?.folderId === folder.id ? openPanel.name : null;
    const folderUrl = `/penugasan/${assignmentId}/folder/${folder.id}`;
    const close = () => setOpenPanel(null);
    const toggle = (name) => setOpenPanel(panel === name ? null : { folderId: folder.id, name });
    const excluded = descendantIds(folder.id, childrenByParent);
    const moveTargets = ordered.map((entry) => entry.folder).filter((target) => target.can.createSubfolder && !excluded.has(target.id) && target.id !== folder.parent_id);

    const actions = [
        folder.can.createSubfolder && { key: 'subfolder', label: 'Subfolder baru' },
        folder.can.rename && { key: 'rename', label: 'Ubah nama' },
        folder.can.move && moveTargets.length > 0 && { key: 'move', label: 'Pindahkan' },
        folder.can.changeLabel && folder.allowed_labels.length > 1 && { key: 'label', label: 'Ubah label' },
    ].filter(Boolean);

    const buttons =
        actions.length > 0 || folder.can.archive ? (
            <>
                {actions.map((action) => (
                    <Button key={action.key} size="sm" variant="secondary" aria-expanded={panel === action.key} onClick={() => toggle(action.key)}>
                        {action.label}
                    </Button>
                ))}
                {folder.can.archive && (
                    <Button size="sm" variant="danger-outline" onClick={() => setIsConfirmingArchive(true)}>
                        Arsipkan
                    </Button>
                )}
                {folder.can.archive && (
                    <Modal open={isConfirmingArchive} onClose={() => setIsConfirmingArchive(false)} title="Arsipkan folder ini beserta isinya?">
                        <p className="text-isi leading-normal text-teks-2">{folder.path}</p>
                        <Form action={`${folderUrl}/arsip`} method="post" onSuccess={() => setIsConfirmingArchive(false)} className="flex flex-wrap gap-2">
                            {({ processing }) => (
                                <>
                                    <Button type="submit" variant="danger-outline" disabled={processing}>
                                        Ya, arsipkan
                                    </Button>
                                    <Button variant="secondary" onClick={() => setIsConfirmingArchive(false)}>
                                        Batal
                                    </Button>
                                </>
                            )}
                        </Form>
                    </Modal>
                )}
            </>
        ) : null;

    const forms = {
        subfolder: (
            <PanelForm action={`/penugasan/${assignmentId}/folder`} method="post" submitLabel="Buat" onDone={close}>
                <input type="hidden" name="parent_id" value={folder.id} />
                <div className="grid gap-3 md:grid-cols-[1fr_200px]">
                    <Field label="Nama subfolder">
                        <Input name="name" maxLength={100} autoFocus />
                    </Field>
                    <Field label="Label">
                        <Select name="classification" defaultValue={folder.classification}>
                            {folder.allowed_child_labels.map((label) => (
                                <option key={label} value={label}>
                                    {labelNames[label]}
                                </option>
                            ))}
                        </Select>
                    </Field>
                </div>
            </PanelForm>
        ),
        rename: (
            <PanelForm action={folderUrl} method="patch" submitLabel="Simpan" onDone={close}>
                <Field label="Nama folder">
                    <Input name="name" defaultValue={folder.name} maxLength={100} autoFocus />
                </Field>
            </PanelForm>
        ),
        move: (
            <PanelForm action={folderUrl} method="patch" submitLabel="Pindahkan" onDone={close}>
                <Field label="Folder tujuan">
                    <Select name="parent_id" defaultValue="">
                        <option value="" disabled>
                            Pilih folder tujuan
                        </option>
                        {moveTargets.map((target) => (
                            <option key={target.id} value={target.id}>
                                {target.path}
                            </option>
                        ))}
                    </Select>
                </Field>
            </PanelForm>
        ),
        label: (
            <PanelForm action={folderUrl} method="patch" submitLabel="Simpan label" onDone={close}>
                <Field label="Label">
                    <Select name="classification" defaultValue={folder.classification}>
                        {folder.allowed_labels.map((label) => (
                            <option key={label} value={label}>
                                {labelNames[label]}
                            </option>
                        ))}
                    </Select>
                </Field>
            </PanelForm>
        ),
    };

    return { buttons, panel: panel ? <div key={`${folder.id}-${panel}`}>{forms[panel]}</div> : null };
}
