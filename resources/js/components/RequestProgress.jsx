import Badge from './Badge';

/**
 * Ringkasan kemajuan permintaan (US-39): hanya jumlah yang tidak nol yang tampil.
 */
export default function RequestProgress({ progress }) {
    const chips = [
        { key: 'accepted', tone: 'sukses', text: progress.requested > 0 ? `${progress.accepted} dari ${progress.requested} diterima` : null },
        { key: 'overdue', tone: 'bahaya', text: progress.overdue > 0 ? `${progress.overdue} terlambat` : null },
        { key: 'needs_fix', tone: 'peringatan', text: progress.needs_fix > 0 ? `${progress.needs_fix} perlu perbaikan` : null },
        { key: 'awaiting_review', tone: 'aksen', text: progress.awaiting_review > 0 ? `${progress.awaiting_review} menunggu diperiksa` : null },
        { key: 'not_uploaded', tone: 'netral', text: progress.not_uploaded > 0 ? `${progress.not_uploaded} belum diunggah` : null },
        { key: 'uploaded', tone: 'netral', text: progress.requested === 0 && progress.uploaded === 0 ? 'Belum ada unggahan' : null },
    ].filter((chip) => chip.text !== null);

    return (
        <span className="flex flex-wrap items-center gap-1.5">
            {chips.map((chip) => (
                <Badge key={chip.key} tone={chip.tone} size="md">
                    {chip.text}
                </Badge>
            ))}
        </span>
    );
}
