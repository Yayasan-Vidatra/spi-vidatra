<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\FolderPurpose;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\User;
use App\Notifications\LinkedDocumentHasNewerVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Tautan bukti ke dokumen unit yang Diterima (US-51 sampai US-53). Dipakai saat auditor menerima dokumen dan saat ia
 * menautkannya sendiri, sehingga pembuatan dan log-nya satu jalur.
 */
class EvidenceLinks
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Menautkan versi Diterima ke 04 Bukti Unit penugasan terkait, di dalam transaksi penerimaannya. Dokumen yang sudah punya
     * tautan di sana tidak ditautkan lagi: tautannya tetap ke versi lama sampai auditor memperbaruinya (US-52). Bila
     * foldernya tidak bisa menerima tautan, penerimaannya tetap tersimpan dan tautannya disusulkan permintaan:susulkan-tautan.
     */
    public function linkAccepted(RequestItem $item, User $reviewer): void
    {
        $assignment = $item->documentRequest->batch->assignment;

        if ($assignment === null || $item->evidence_version_id === $item->accepted_version_id) {
            return;
        }

        $folder = $assignment->standardFolder(FolderPurpose::BuktiUnit);

        // Terkunci karena penugasannya ditutup tidak menghalangi: dokumennya Diterima sebelum itu.
        if ($folder === null || $folder->isArchived() || ($folder->is_locked && ! $assignment->isClosed())) {
            $this->markPending($item);

            return;
        }

        if (! $folder->fileLinks()->where('file_id', $item->file_id)->exists()) {
            $this->create($folder, $item, $reviewer);
        }

        if ($item->evidence_link_pending_since !== null) {
            $item->forceFill(['evidence_link_pending_since' => null])->save();
        }
    }

    /**
     * Tautan baru ke versi Diterima dokumen itu, atau null bila versi itu sudah ditautkan di folder ini. Panggil di dalam
     * transaksi, setelah baris dokumennya dikunci.
     */
    public function create(Folder $folder, RequestItem $item, User $creator): ?FileLink
    {
        $link = (new FileLink)->forceFill([
            'folder_id' => $folder->id,
            'file_id' => $item->file_id,
            'file_version_id' => $item->accepted_version_id,
            'created_by' => $creator->id,
        ]);

        try {
            DB::transaction(fn (): bool => $link->save());
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        $this->auditLogger->record(AuditAction::FileLinked, $link, $link->auditProperties(), $creator);

        return $link;
    }

    /**
     * Mengabari auditor bahwa tautannya memakai versi yang sudah digantikan versi Diterima yang baru (US-52), per penugasan
     * yang masih aktif. Penerimanya pembuat tautan dan auditor yang ditunjuk, selama ia boleh membuka dokumennya; yang baru
     * saja menerima versinya tidak. Panggil setelah commit.
     */
    public function notifyNewerVersion(RequestItem $item, User $reviewer): void
    {
        $this->outdatedLinks($item)
            ->groupBy(fn (FileLink $link): int => $link->folder->assignment_id)
            ->each(function (Collection $links) use ($item, $reviewer): void {
                $assignment = $links->first()->folder->assignment;
                $recipients = User::query()
                    ->where('is_active', true)
                    ->whereKeyNot($reviewer->id)
                    ->where(fn (Builder $users) => $users
                        ->whereIn('id', $links->pluck('created_by'))
                        ->orWhereIn('id', $assignment->members()->select('user_id')))
                    ->get()
                    ->filter(fn (User $user): bool => Gate::forUser($user)->allows('view', $links->first()));

                Notification::send($recipients, new LinkedDocumentHasNewerVersion($links->first(), $item, $links->count()));
            });
    }

    /**
     * Tautan di penugasan aktif yang masih menunjuk versi sebelum versi Diterima dokumen ini.
     *
     * @return Collection<int, FileLink>
     */
    public function outdatedLinks(RequestItem $item): Collection
    {
        if ($item->file_id === null || $item->accepted_version_id === null) {
            return new Collection;
        }

        return FileLink::query()
            ->where('file_id', $item->file_id)
            ->where('file_version_id', '!=', $item->accepted_version_id)
            ->with(['folder.assignment', 'version', 'file.requestItem'])
            ->orderBy('id')
            ->get()
            ->reject(fn (FileLink $link): bool => $link->folder->assignment->isClosed())
            ->values();
    }

    private function markPending(RequestItem $item): void
    {
        if ($item->evidence_link_pending_since !== null) {
            return;
        }

        $item->forceFill(['evidence_link_pending_since' => now()])->save();
        Log::warning('Dokumen yang Diterima belum bisa ditautkan ke folder bukti penugasannya; disusulkan permintaan:susulkan-tautan.', [
            'request_item_id' => $item->id,
            'assignment_id' => $item->documentRequest->batch->assignment_id,
        ]);
    }
}
