import { Form, Link } from '@inertiajs/react';
import Alert from './Alert';
import Button from './Button';
import ClassificationBadge from './ClassificationBadge';
import Field, { Select } from './Field';
import Ikon from './Ikon';

/**
 * Bagian daftar isi folder yang dipakai bersama oleh ruang Permintaan Dokumen (H-17) dan Penugasan (H-05), sehingga
 * keduanya tampil dan bekerja sama (US-54).
 */
export function RowAction({ children, danger = false, ...props }) {
    return (
        <button type="button" className={`min-h-8 cursor-pointer text-isi font-medium hover:underline ${danger ? 'text-bahaya' : 'text-aksen-tua'}`} {...props}>
            {children}
        </button>
    );
}

/**
 * Tombol tindakan satu baris. `actions`: `{ label, name, danger, onClick }`; `name` melengkapi label untuk pembaca layar.
 */
export function RowActions({ actions }) {
    return actions.filter(Boolean).map((action) => (
        <RowAction key={action.label} danger={action.danger} aria-label={`${action.label} ${action.name}`} onClick={action.onClick}>
            {action.label}
        </RowAction>
    ));
}

/**
 * Nama berkas dengan tautan ke halamannya; tanpa tautan bila isinya tidak boleh dibuka.
 */
export function FileName({ file, className = '' }) {
    return file.url ? (
        <Link href={file.url} className={`tautan font-medium break-all ${className}`}>
            {file.name}
        </Link>
    ) : (
        <span className={`font-medium break-all ${className}`}>{file.name}</span>
    );
}

export function FolderRow({ folder, href, count, note, actions = [] }) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-6 py-3.5 max-md:px-4">
            <Link href={href} className="flex min-w-0 flex-[1_1_260px] items-center gap-2.5 text-isi font-medium text-aksen-tua hover:underline">
                <Ikon name="folder" />
                <span className="min-w-0 break-words">
                    {folder.name}
                    {note && <span className="block text-ket font-normal text-teks-3">{note}</span>}
                </span>
                {folder.classification === 'rahasia' && <ClassificationBadge value={folder.classification} label={folder.classification_label} />}
            </Link>
            <span className="flex flex-wrap items-center gap-x-4">
                <span className="text-ket text-teks-3">{count}</span>
                <RowActions actions={actions} />
            </span>
        </li>
    );
}

export function DialogForm({ action, method, submitLabel, danger = false, onDone, children }) {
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

export function MoveField({ name, targets }) {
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
