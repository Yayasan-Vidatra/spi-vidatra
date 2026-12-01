<?php

namespace App\Http\Controllers;

use App\Enums\RoleSlug;
use App\Models\File;
use App\Models\Folder;
use App\Models\Share;
use App\Models\User;
use App\Services\FolderFileList;
use App\Services\ShareAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H-10 Dibagikan kepada Saya (US-19): share yang sedang berjalan untuk pengguna. Auditor membuka folder dan berkas
 * di halaman biasa; penerima di luar tim SPI membaca berkasnya dalam mode baca saja ber-watermark (US-21).
 */
class SharedWithMeController extends Controller
{
    public function __construct(private ShareAccess $shareAccess) {}

    public function index(Request $request, FolderFileList $folderFileList): Response
    {
        Gate::authorize('viewSharedWithMe', Share::class);

        $user = $request->user();

        return Inertia::render('Dibagikan/Index', [
            'shares' => $this->shareAccess->sharesFor($user)
                ->load('sharer')
                ->sortBy('expires_on')
                ->map(fn (Share $share): array => [
                    'id' => $share->id,
                    'type' => $share->shareable instanceof Folder ? 'folder' : 'berkas',
                    'name' => $share->shareable instanceof Folder ? $share->shareable->name : $share->shareable->original_name,
                    'classification_label' => $share->shareable->classification->label(),
                    'classification' => $share->shareable->classification->value,
                    // Seperti H-08, kode dan judul penugasan tidak ditampilkan ke unit.
                    'assignment_code' => $user->hasRole(RoleSlug::PicUnit) ? null : $share->assignment()?->code,
                    'permission_label' => $share->permission->label(),
                    'expires_on' => $share->expires_on->toDateString(),
                    'shared_by' => $share->sharer->name,
                    'url' => match (true) {
                        ! $user->isSpiTeamMember() => null,
                        $share->shareable instanceof Folder => $folderFileList->folderUrl($share->shareable),
                        default => route('berkas.show', $share->shareable),
                    },
                    'files' => $user->isSpiTeamMember() ? [] : $this->readOnlyFiles($user, $share),
                ])
                ->values(),
        ]);
    }

    /**
     * Berkas yang dibaca penerima di luar tim SPI (US-21): berkas yang dibagikan, atau isi folder yang dibagikan
     * termasuk subfoldernya, tanpa isi Rahasia bila folder itu sendiri tidak Rahasia.
     *
     * @return list<array{id: int, name: string, url: string|null, note: string|null}>
     */
    private function readOnlyFiles(User $user, Share $share): array
    {
        $files = $share->shareable instanceof File
            ? collect([$share->shareable])
            : File::query()
                ->whereIn('folder_id', $share->shareable->selfAndDescendants()->pluck('id'))
                ->with(['folder', 'currentVersion'])
                ->orderBy('original_name')
                ->get();

        return $files
            ->filter(fn (File $file): bool => $this->shareAccess->sharesCoveringFile($user, $file)->isNotEmpty())
            ->map(function (File $file) use ($user): array {
                $access = Gate::forUser($user)->inspect('readShared', $file);

                return [
                    'id' => $file->id,
                    'name' => $file->original_name,
                    'url' => $access->allowed() ? route('dibagikan.baca', $file) : null,
                    'note' => $access->message(),
                ];
            })
            ->values()
            ->all();
    }
}
