import Card from './Card';
import RequestItemStatusBadge from './RequestItemStatusBadge';

/**
 * Kartu satu slot permintaan dokumen (H-07 dan H-08): nama, keterangan, status, lalu isi slot.
 */
export default function RequestItemCard({ item, meta, aside, children }) {
    return (
        <Card as="li" padded>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex min-w-0 flex-col gap-1">
                    <h2 className="text-judul font-semibold break-words">{item.name}</h2>
                    {item.description && <p className="text-isi leading-normal text-teks-2">{item.description}</p>}
                    {meta && <p className="text-ket text-teks-3">{meta}</p>}
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <RequestItemStatusBadge status={item.status} label={item.status_label} isOverdue={item.is_overdue} />
                    {aside}
                </div>
            </div>
            {children}
        </Card>
    );
}
