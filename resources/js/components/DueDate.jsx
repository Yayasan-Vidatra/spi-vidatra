import { formatDate } from './fileFormat';

/**
 * Tenggat permintaan; `children` tampil tepat setelah tanggalnya. Tanda "(sudah lewat)" hanya untuk yang belum Selesai.
 */
export default function DueDate({ date, isPastDue, status, children }) {
    return (
        <>
            {formatDate(date)}
            {children}
            {isPastDue && status !== 'selesai' && <span className="font-medium text-bahaya"> (sudah lewat)</span>}
        </>
    );
}
