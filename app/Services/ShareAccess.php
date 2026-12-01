<?php

namespace App\Services;

use App\Enums\SharePermission;
use App\Models\File;
use App\Models\Folder;
use App\Models\Share;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;

/**
 * Akses yang diberikan lewat berbagi (US-19). Share folder mencakup folder itu dan isinya, kecuali isi Rahasia di
 * dalam folder yang tidak berlabel Rahasia: isi Rahasia hanya terbuka bila folder atau berkas Rahasia itu sendiri
 * yang dibagikan, sehingga berbagi Rahasia ke luar tim SPI selalu melewati persetujuan Dewan Pengawas.
 */
class ShareAccess
{
    public function __construct(private Request $request) {}

    /**
     * Share berjalan yang diterima pengguna, dimuat sekali per permintaan HTTP karena policy memanggilnya per folder
     * dan per berkas.
     *
     * @return Collection<int, Share>
     */
    public function sharesFor(User $user): Collection
    {
        $key = "share-access.{$user->id}";

        if (! $this->request->attributes->has($key)) {
            $this->request->attributes->set($key, Share::query()
                ->running()
                ->receivedBy($user)
                ->with(['shareable' => fn (MorphTo $morphTo) => $morphTo->morphWith([File::class => ['folder']])])
                ->get()
                ->filter(fn (Share $share): bool => $share->shareable !== null && ! ($share->shareable instanceof File && $share->shareable->trashed()))
                ->values());
        }

        return $this->request->attributes->get($key);
    }

    /**
     * Hak terluas yang diterima pengguna atas folder ini, atau null bila tidak ada share yang mencakupnya.
     */
    public function folderPermission(User $user, Folder $folder): ?SharePermission
    {
        return $this->sharesFor($user)
            ->filter(fn (Share $share): bool => $share->shareable instanceof Folder
                && $folder->isSameOrDescendantOf($share->shareable)
                && (! $folder->isWithinConfidential() || $share->shareable->isWithinConfidential()))
            ->map->permission
            ->reduce(fn (?SharePermission $widest, SharePermission $permission): SharePermission => $widest?->includes($permission) ? $widest : $permission);
    }

    /**
     * Share berjalan yang mencakup berkas ini: share berkas itu sendiri, atau share folder di atasnya.
     *
     * @return Collection<int, Share>
     */
    public function sharesCoveringFile(User $user, File $file): Collection
    {
        if ($file->trashed()) {
            return new Collection;
        }

        return $this->sharesFor($user)
            ->filter(fn (Share $share): bool => $share->shareable instanceof File
                ? $share->shareable->is($file)
                : $file->folder->isSameOrDescendantOf($share->shareable)
                    && (! $file->requiresEncryption() || $share->shareable->isWithinConfidential()))
            ->values();
    }

    /**
     * Whether the user receives any running share of a folder in the assignment.
     */
    public function hasFolderShareInAssignment(User $user, int $assignmentId): bool
    {
        return $this->sharesFor($user)->contains(fn (Share $share): bool => $share->shareable instanceof Folder
            && $share->shareable->assignment_id === $assignmentId);
    }
}
