/**
 * Bilah kemajuan dokumen yang diminta: diterima, menunggu diperiksa, perlu perbaikan, terlambat, dan sisanya. Selalu hiasan;
 * angkanya tertulis di RequestProgress.
 */
export default function ProgressBar({ progress, besar = false }) {
    // Terlambat mencakup yang belum diunggah dan yang perlu perbaikan, jadi dikurangkan dari keduanya.
    const lateFixes = Math.min(progress.needs_fix, Math.max(progress.overdue - progress.not_uploaded, 0));
    const segments = [
        { key: 'accepted', count: progress.accepted, color: 'bg-sukses' },
        { key: 'awaiting_review', count: progress.awaiting_review, color: 'bg-aksen-muda' },
        { key: 'needs_fix', count: progress.needs_fix - lateFixes, color: 'bg-folder' },
        { key: 'overdue', count: progress.overdue, color: 'bg-titik' },
        { key: 'rest', count: progress.not_uploaded - (progress.overdue - lateFixes), color: 'bg-sisa' },
    ].filter((segment) => segment.count > 0);

    return (
        <span aria-hidden="true" className={`flex w-full gap-1 ${besar ? 'h-4' : 'h-2.5'}`}>
            {segments.length === 0 && <span className="flex-1 rounded-full bg-sisa" />}
            {segments.map((segment) => (
                <span key={segment.key} style={{ flexGrow: segment.count }} className={`basis-0 rounded-full ${segment.color}`} />
            ))}
        </span>
    );
}
