import { Form, Link } from '@inertiajs/react';
import { RowMenu } from './ActionMenu';
import Alert from './Alert';
import Button from './Button';
import ClassificationBadge from './ClassificationBadge';
import Field, { Select } from './Field';
import Ikon from './Ikon';
import { FileTile, FolderIkon } from './Penanda';

/**
 * Bagian daftar isi folder yang dipakai bersama oleh ruang Permintaan Dokumen (H-17) dan Penugasan (H-05), sehingga
 * keduanya tampil dan bekerja sama (US-54).
 */
const gridColumns = '@2xl:grid-cols-[42px_minmax(0,1fr)_190px_120px_44px]';

/**
 * Daftar isi folder: nama, asal, tanggal, dan menu titik tiga. Kolomnya mengikuti lebar daftar, bukan lebar layar, sehingga
 * tetap rapi saat panel rincian terbuka; di daftar yang sempit asal dan tanggal turun ke bawah nama.
 */
export function ContentList({ sourceLabel = 'Dari', dateLabel = 'Ditambahkan', children }) {
    return (
        <div className="@container">
            <div aria-hidden="true" className={`hidden gap-x-3.5 border-b border-garis-dalam px-3 pb-2.5 text-ket font-semibold text-teks-3 @2xl:grid ${gridColumns}`}>
                <span className="col-span-2">Nama</span>
                <span>{sourceLabel}</span>
                <span>{dateLabel}</span>
            </div>
            <ul className="divide-y divide-garis-dalam">{children}</ul>
        </div>
    );
}

/**
 * Satu baris isi folder. `onSelect` membuka rincian saat bagian baris yang bukan tautan atau tombol diklik.
 */
export function ContentRow({ icon, title, meta, badges, source, date, menu, isSelected = false, onSelect, children }) {
    const select = (event) => {
        if (!event.target.closest('a, button, input, [data-menu]')) {
            onSelect();
        }
    };

    return (
        <li onClick={onSelect && select} className={`px-3 py-2.5 max-md:px-1 ${isSelected ? 'bg-aksen-tint' : 'hover:bg-permukaan-redup'} ${onSelect ? 'xl:cursor-pointer' : ''}`}>
            <div className={`grid grid-cols-[42px_minmax(0,1fr)_44px] items-center gap-x-3.5 ${gridColumns}`}>
                <span className="row-span-2 flex justify-center self-center @2xl:row-span-1">{icon}</span>
                <span className="col-start-2 row-start-1 flex min-w-0 flex-col items-start gap-0.5">
                    {title}
                    {meta && <span className="text-ket text-teks-3">{meta}</span>}
                    {badges && <span className="flex flex-wrap gap-1.5 pt-0.5 empty:hidden">{badges}</span>}
                </span>
                <span className="col-start-2 row-start-2 flex min-w-0 flex-wrap items-center gap-x-1.5 pt-0.5 text-ket text-teks-3 @2xl:contents @2xl:text-isi">
                    {source && <span className="flex min-w-0 items-center gap-2 break-words @2xl:col-start-3 @2xl:row-start-1 @2xl:text-isi @2xl:text-teks-2">{source}</span>}
                    {date && <span className="whitespace-nowrap before:mr-1.5 before:content-['·'] @2xl:col-start-4 @2xl:row-start-1 @2xl:text-isi @2xl:text-teks-2 @2xl:before:hidden">{date}</span>}
                </span>
                <span className="col-start-3 row-span-2 row-start-1 @2xl:col-start-5 @2xl:row-span-1">{menu}</span>
            </div>
            {children && <div className="flex flex-col gap-2 pt-2 pl-14 empty:hidden">{children}</div>}
        </li>
    );
}

/**
 * Nama berkas dengan tautan ke halamannya; tanpa tautan bila isinya tidak boleh dibuka.
 */
export function FileName({ file, className = '' }) {
    return file.url ? (
        <Link href={file.url} className={`font-semibold text-teks [overflow-wrap:anywhere] hover:text-aksen-tua hover:underline ${className}`}>
            {file.name}
        </Link>
    ) : (
        <span className={`font-semibold [overflow-wrap:anywhere] ${className}`}>{file.name}</span>
    );
}

export function FolderRow({ folder, href, count, note, actions = [] }) {
    return (
        <ContentRow
            icon={<FolderIkon size={36} />}
            title={
                <Link href={href} className="text-isi-besar font-semibold break-words text-teks hover:text-aksen-tua hover:underline">
                    {folder.name}
                </Link>
            }
            meta={note}
            badges={folder.classification === 'rahasia' && <ClassificationBadge value={folder.classification} label={folder.classification_label} />}
            source={count}
            menu={<RowMenu name={`folder ${folder.name}`} actions={actions} />}
        />
    );
}

/**
 * Rincian satu berkas atau dokumen unit: `facts` pasangan label dan nilai, `children` pemberitahuan, `actions` tombolnya.
 */
export function FileDetails({ file, facts, actions, children }) {
    return (
        <div className="flex flex-col gap-4">
            <div className="flex h-36 items-center justify-center rounded-kartu bg-permukaan-redup">
                <FileTile name={file.extension ?? file.name} size="besar" />
            </div>
            <h2 className="text-judul font-bold [overflow-wrap:anywhere]">{file.name}</h2>
            {children}
            <dl className="grid grid-cols-[96px_minmax(0,1fr)] gap-x-3 gap-y-2 text-isi">
                {facts.filter(([, value]) => value).map(([label, value]) => (
                    <div key={label} className="contents">
                        <dt className="text-teks-3">{label}</dt>
                        <dd className="font-medium [overflow-wrap:anywhere]">{value}</dd>
                    </div>
                ))}
            </dl>
            <div className="flex flex-wrap gap-2 *:flex-1">{actions}</div>
        </div>
    );
}

/**
 * Panel rincian di kanan daftar (≥1280px). Di layar yang lebih kecil rinciannya dibuka sebagai dialog.
 */
export function DetailPanel({ label, onClose, children }) {
    return (
        <aside aria-label={label} className="relative w-[300px] shrink-0 border-l border-garis-dalam pl-6 max-xl:hidden">
            <button type="button" aria-label="Tutup rincian" onClick={onClose} className="absolute top-1 right-1 z-10 flex size-kontrol cursor-pointer items-center justify-center rounded-full text-teks-3 hover:bg-netral-latar">
                <Ikon name="tutup" size={18} />
            </button>
            <div className="sticky top-[calc(var(--spacing-bilah)+12px)]">{children}</div>
        </aside>
    );
}

export const hasRoomForPanel = () => window.matchMedia?.('(min-width: 1280px)').matches ?? true;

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
