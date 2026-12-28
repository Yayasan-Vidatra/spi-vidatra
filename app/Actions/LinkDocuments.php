<?php

namespace App\Actions;

use App\Enums\RequestItemStatus;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Models\User;
use App\Services\EvidenceLinks;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Auditor menautkan beberapa dokumen unit yang Diterima ke satu folder penugasan (US-51). Semuanya berhasil atau tidak sama
 * sekali; versi yang sudah ditautkan di folder itu dilewati.
 */
class LinkDocuments
{
    private const int DeadlockAttempts = 3;

    /**
     * Sengaja umum, agar tidak mengungkap dokumen yang tidak boleh dilihat pengguna.
     */
    public const string UnavailableMessage = 'Sebagian dokumen tidak bisa ditautkan lagi, misalnya karena baru saja dibuka lagi untuk diperbaiki. Muat ulang halaman dan pilih lagi.';

    public const string FolderMessage = 'Folder ini tidak menerima tautan lagi. Muat ulang halaman.';

    public function __construct(private EvidenceLinks $evidenceLinks) {}

    /**
     * @param  list<int>  $requestItemIds
     * @return int jumlah tautan baru
     */
    public function handle(User $user, Folder $folder, array $requestItemIds): int
    {
        return DB::transaction(function () use ($user, $folder, $requestItemIds): int {
            // Urutan kunci sama dengan pemeriksaan dokumen: dokumennya dulu, lalu foldernya. Berkasnya ikut dikunci agar
            // tidak terhapus tepat saat ditautkan.
            $items = RequestItem::query()->whereKey($requestItemIds)->orderBy('id')->lockForUpdate()->get()->load([
                'file' => fn (Relation $file) => $file->orderBy('id')->sharedLock(),
                'file.folder',
                'documentRequest.unit',
            ]);
            $folder = Folder::query()->sharedLock()->findOrFail($folder->id);

            if (Gate::forUser($user)->denies('create', [FileLink::class, $folder])) {
                throw ValidationException::withMessages(['items' => self::FolderMessage]);
            }

            $areAvailable = $items->count() === count($requestItemIds)
                && $items->every(fn (RequestItem $item): bool => $item->status === RequestItemStatus::Diterima
                    && $item->file !== null
                    && Gate::forUser($user)->allows('view', $item->file));

            if (! $areAvailable) {
                throw ValidationException::withMessages(['items' => self::UnavailableMessage]);
            }

            return $items->filter(fn (RequestItem $item): bool => $this->evidenceLinks->create($folder, $item, $user) !== null)->count();
        }, self::DeadlockAttempts);
    }
}
