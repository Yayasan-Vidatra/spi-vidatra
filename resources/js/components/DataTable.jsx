import { Link } from '@inertiajs/react';

const densities = {
    lapang: 'py-[18px]',
    sedang: 'py-4',
    padat: 'py-3.5',
};

/**
 * Tabel data (≥768px) yang berganti kartu bertumpuk di bawah 768px. Kolom: `{ header, width, cell(row), rowHeader,
 * className }`; `card(row)` menggambar satu kartu HP (lihat CardRow). Dengan `scroll`, tabelnya bergulir
 * mendatar di dalam kartu (log audit), selebar minimal `minWidth`; tanpa `card`, tabel itu juga dipakai di HP.
 */
export default function DataTable({ columns, rows, rowKey = (row) => row.id, card, scroll = false, minWidth = 820, density = 'lapang', topBorder = false, caption }) {
    const inline = density === 'padat' ? 'px-3 first:pl-6 last:pr-6' : 'px-6';
    const cellPadding = `${inline} ${densities[density]}`;
    const table = (
        <table className="w-full border-separate border-spacing-0 text-isi">
            {caption && <caption className="sr-only">{caption}</caption>}
            <thead>
                <tr>
                    {columns.map((column, index) => (
                        <th
                            key={index}
                            scope="col"
                            style={column.width ? { width: column.width } : undefined}
                            className={`border-b border-garis-dalam ${inline} py-2.5 text-left text-ket font-semibold text-teks-3 ${topBorder ? 'border-t' : ''}`}
                        >
                            {column.header}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody className="[&>tr:last-child>*]:border-b-0">
                {rows.map((row) => (
                    <tr key={rowKey(row)} className="hover:bg-permukaan-redup">
                        {columns.map((column, index) => {
                            const Cell = column.rowHeader ? 'th' : 'td';

                            return (
                                <Cell
                                    key={index}
                                    scope={column.rowHeader ? 'row' : undefined}
                                    className={`border-b border-garis-dalam text-left align-top ${cellPadding} ${column.rowHeader ? 'font-semibold' : ''} ${column.className ?? ''}`}
                                >
                                    {column.cell(row)}
                                </Cell>
                            );
                        })}
                    </tr>
                ))}
            </tbody>
        </table>
    );

    const cards = card && (
        <ul data-tampilan="kartu" className={`divide-y divide-garis-dalam md:hidden ${topBorder ? 'border-t border-garis-dalam' : ''}`}>
            {rows.map((row) => (
                <li key={rowKey(row)}>{card(row)}</li>
            ))}
        </ul>
    );

    if (scroll) {
        // min-width pada <table> tidak dijamin dihormati browser; pembungkus blok yang menahan lebarnya.
        return (
            <>
                <div data-tampilan="gulir" className={`overflow-x-auto ${card ? 'max-md:hidden' : ''}`}>
                    <div style={{ minWidth }}>{table}</div>
                </div>
                {card && cards}
            </>
        );
    }

    if (!card) {
        return <div className="max-md:overflow-x-auto">{table}</div>;
    }

    return (
        <>
            <div data-tampilan="tabel" className="max-md:hidden">
                {table}
            </div>
            {cards}
        </>
    );
}

/**
 * Isi satu kartu HP: judul (tautan aksen), keterangan 13px, lalu chip atau isi lain. Dengan `aside`, chip di kanan.
 */
export function CardRow({ href, title, meta, aside, children }) {
    const body = (
        <>
            <span className="flex min-w-0 flex-1 flex-col gap-1.5">
                <span className="text-isi-besar font-semibold break-words">{title}</span>
                {meta && <span className="text-ket text-teks-3">{meta}</span>}
                {children}
            </span>
            {aside && <span className="shrink-0 self-center">{aside}</span>}
        </>
    );
    const className = 'flex justify-between gap-3 px-4 py-3.5 text-teks';

    return href ? (
        <Link href={href} className={`${className} hover:bg-permukaan-redup`}>
            {body}
        </Link>
    ) : (
        <div className={className}>{body}</div>
    );
}
