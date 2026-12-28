<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\FileLink;
use App\Models\RequestItem;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Auditor memindahkan tautan ke versi Diterima yang lebih baru (US-52). Versi lamanya tetap tersimpan dan tercatat di log.
 */
class UpdateFileLink
{
    public const string UnavailableMessage = 'Tautan ini tidak bisa diperbarui lagi. Muat ulang halaman.';

    public const string AlreadyLinkedMessage = 'Versi terbaru dokumen ini sudah ditautkan di folder ini. Lepas tautan yang lama bila tidak diperlukan.';

    public function __construct(private AuditLogger $auditLogger) {}

    public function handle(User $user, FileLink $link): FileLink
    {
        return DB::transaction(function () use ($user, $link): FileLink {
            // Dokumennya dikunci dulu, seperti saat diperiksa, lalu tautannya.
            RequestItem::query()->where('file_id', $link->file_id)->lockForUpdate()->first();
            $link = FileLink::query()->lockForUpdate()->findOrFail($link->id);

            if (Gate::forUser($user)->denies('update', $link)) {
                throw ValidationException::withMessages(['link' => self::UnavailableMessage]);
            }

            $newVersion = $link->newerAcceptedVersion();

            if (FileLink::query()->where('folder_id', $link->folder_id)->where('file_version_id', $newVersion->id)->exists()) {
                throw ValidationException::withMessages(['link' => self::AlreadyLinkedMessage]);
            }

            $previousVersion = $link->version;
            $link->forceFill(['file_version_id' => $newVersion->id])->save();
            $link->setRelation('version', $newVersion);

            $this->auditLogger->record(AuditAction::FileLinkUpdated, $link, [
                ...$link->auditProperties(),
                'previous_version' => $previousVersion->version_number,
                'previous_version_id' => $previousVersion->id,
            ], $user);

            return $link;
        });
    }
}
