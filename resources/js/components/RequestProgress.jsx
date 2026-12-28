import ProgressBar from './ProgressBar';

const tones = {
    sukses: 'text-sukses',
    bahaya: 'font-semibold text-bahaya',
    peringatan: 'text-peringatan',
    aksen: 'text-aksen-tua',
    netral: 'text-teks-3',
};

/**
 * Kemajuan permintaan (US-39): bilah berwarna dengan jumlahnya di bawah. Hanya jumlah yang tidak nol yang tampil.
 */
export default function RequestProgress({ progress }) {
    const extra = progress.extra_awaiting_review ?? 0;
    const awaiting = progress.awaiting_review - extra;
    const counts = [
        { key: 'accepted', tone: 'sukses', text: progress.requested > 0 ? `${progress.accepted} dari ${progress.requested} diterima` : null },
        { key: 'overdue', tone: 'bahaya', text: progress.overdue > 0 ? `${progress.overdue} terlambat` : null },
        { key: 'needs_fix', tone: 'peringatan', text: progress.needs_fix > 0 ? `${progress.needs_fix} perlu perbaikan` : null },
        { key: 'awaiting_review', tone: 'aksen', text: awaiting > 0 ? `${awaiting} menunggu diperiksa` : null },
        { key: 'not_uploaded', tone: 'netral', text: progress.not_uploaded > 0 ? `${progress.not_uploaded} belum diunggah` : null },
        { key: 'extra', tone: 'aksen', text: extra > 0 ? `${extra} berkas tambahan menunggu diperiksa` : null },
        { key: 'uploaded', tone: 'netral', text: progress.requested === 0 && progress.uploaded === 0 ? 'Belum ada unggahan' : null },
    ].filter((count) => count.text !== null);

    return (
        <span className="flex w-full min-w-0 flex-col gap-1.5">
            <ProgressBar progress={progress} />
            <span className="flex flex-wrap gap-x-3 gap-y-0.5 text-ket">
                {counts.map((count) => (
                    <span key={count.key} className={tones[count.tone]}>
                        {count.text}
                    </span>
                ))}
            </span>
        </span>
    );
}
