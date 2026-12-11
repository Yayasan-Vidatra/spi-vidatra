import { Children } from 'react';

const noteTones = {
    sukses: 'text-sukses',
    peringatan: 'text-peringatan',
    bahaya: 'text-bahaya',
    biasa: 'text-teks-2',
    redup: 'text-teks-3',
};

/**
 * Kartu angka ringkasan. `status` untuk kartu kondisi seperti di log audit (nilai 20px berwarna, padding 20px);
 * bawaannya angka 40px (32px di HP).
 */
export default function StatTile({ label, value, note, noteTone = 'biasa', valueTone, status = false, children }) {
    const valueClass = status
        ? `text-status font-semibold ${valueTone ? noteTones[valueTone] : ''}`
        : `text-angka font-semibold tracking-judul max-md:text-angka-hp ${valueTone ? noteTones[valueTone] : ''}`;

    return (
        <div className={`flex min-w-0 flex-col rounded-kartu border border-garis bg-permukaan max-md:p-4 ${status ? 'gap-1.5 p-5' : 'gap-2 p-6'}`}>
            <span className="text-isi text-teks-2">{label}</span>
            <span className={`break-words ${valueClass}`}>{value}</span>
            {note && <span className={`text-ket ${noteTones[noteTone]}`}>{note}</span>}
            {children}
        </div>
    );
}

/**
 * Kisi kartu angka: kolom minimal 160px (240px untuk kartu status), jarak 16px. Di bawah 768px dua kolom bila jumlah
 * kartunya genap dan satu kolom bila ganjil, agar tidak ada sel kosong.
 */
export function StatGrid({ label, status = false, children }) {
    const columns = status ? 'grid-cols-[repeat(auto-fit,minmax(240px,1fr))]' : 'grid-cols-[repeat(auto-fit,minmax(160px,1fr))]';
    const phoneColumns = !status && Children.toArray(children).length % 2 === 0 ? 'max-md:grid-cols-2' : 'max-md:grid-cols-1';

    return (
        <section aria-label={label} className={`grid gap-4 ${columns} ${phoneColumns}`}>
            {children}
        </section>
    );
}
