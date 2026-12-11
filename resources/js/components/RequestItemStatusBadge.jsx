import Badge from './Badge';

const tones = {
    menunggu: 'netral',
    diunggah: 'aksen',
    diterima: 'sukses',
    perlu_perbaikan: 'peringatan',
    terlambat: 'bahaya',
};

/**
 * Status slot permintaan dokumen (KF-08). Terlambat ditampilkan menggantikan Menunggu atau Perlu Perbaikan
 * setelah tenggat lewat.
 */
export default function RequestItemStatusBadge({ status, label, isOverdue = false }) {
    return (
        <Badge size="md" tone={tones[isOverdue ? 'terlambat' : status] ?? 'netral'}>
            {isOverdue ? `Terlambat · ${label}` : label}
        </Badge>
    );
}
