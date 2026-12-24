<?php

namespace App\Policies;

use App\Models\FileLink;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Hak atas tautan bukti di folder penugasan (US-51, US-52, PRD r3 Bagian 5). Tautan tidak memperluas akses: isinya hanya
 * dibuka oleh yang berhak atas dokumen aslinya, dan penerima share folder penugasan tidak melihat tautan sama sekali.
 */
class FileLinkPolicy
{
    /**
     * Melihat bahwa ada tautan di folder penugasan ini: tim dan pengawas penugasannya, bukan penerima share.
     */
    public function viewAny(User $user, Folder $folder): bool
    {
        return $folder->assignment !== null && Gate::forUser($user)->allows('view', $folder->assignment);
    }

    /**
     * Membuka dokumennya, beserta nama, unit, dan bidangnya.
     */
    public function view(User $user, FileLink $link): bool
    {
        return $this->viewAny($user, $link->folder) && Gate::forUser($user)->allows('view', $link->file);
    }

    /**
     * Menautkan ke folder ini mengikuti hak mengunggah, kecuali folder 02 dan isinya, yang menampilkan permintaannya sendiri.
     */
    public function create(User $user, Folder $folder): bool
    {
        return $this->viewAny($user, $folder)
            && Gate::forUser($user)->allows('uploadFile', $folder)
            && ! $folder->isWithinRequestsFolder();
    }

    /**
     * Memperbarui tautan ke versi Diterima yang lebih baru; tidak pernah otomatis (US-52).
     */
    public function update(User $user, FileLink $link): bool
    {
        return $this->manages($user, $link) && $link->newerAcceptedVersion() !== null;
    }

    /**
     * Melepas tautan tidak menghapus dokumen asalnya.
     */
    public function delete(User $user, FileLink $link): bool
    {
        return $this->manages($user, $link);
    }

    private function manages(User $user, FileLink $link): bool
    {
        return $this->view($user, $link) && Gate::forUser($user)->allows('uploadFile', $link->folder);
    }
}
