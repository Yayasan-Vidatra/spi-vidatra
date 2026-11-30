<?php

namespace App\Http\Controllers;

use App\Models\Folder;
use App\Models\Share;
use App\Services\FolderFileList;
use App\Services\ShareAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H-10 Dibagikan kepada Saya (US-19): share yang sedang berjalan untuk pengguna. Auditor membuka folder dan berkas
 * di halaman biasa; penerima di luar tim SPI membaca dalam mode baca saja (US-21).
 */
class SharedWithMeController extends Controller
{
    public function index(Request $request, ShareAccess $shareAccess, FolderFileList $folderFileList): Response
    {
        Gate::authorize('viewSharedWithMe', Share::class);

        $user = $request->user();

        return Inertia::render('Dibagikan/Index', [
            'shares' => $shareAccess->sharesFor($user)
                ->load('sharer')
                ->sortBy('expires_on')
                ->map(fn (Share $share): array => [
                    'id' => $share->id,
                    'type' => $share->shareable instanceof Folder ? 'folder' : 'berkas',
                    'name' => $share->shareable instanceof Folder ? $share->shareable->name : $share->shareable->original_name,
                    'classification_label' => $share->shareable->classification->label(),
                    'classification' => $share->shareable->classification->value,
                    'assignment_code' => $share->assignment()?->code,
                    'permission_label' => $share->permission->label(),
                    'expires_on' => $share->expires_on->toDateString(),
                    'shared_by' => $share->sharer->name,
                    'url' => match (true) {
                        ! $user->isSpiTeamMember() => null,
                        $share->shareable instanceof Folder => $folderFileList->folderUrl($share->shareable),
                        default => route('berkas.show', $share->shareable),
                    },
                ])
                ->values(),
        ]);
    }
}
