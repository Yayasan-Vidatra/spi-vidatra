<?php

namespace App\Policies;

use App\Enums\RequestItemStatus;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Hak atas satu dokumen di ruang unit (US-43, US-44). Dicek di server di setiap permintaan.
 */
class RequestItemPolicy
{
    /**
     * Dokumen dari unit atau bidang lain tidak diungkap keberadaannya.
     */
    public function before(User $user, string $ability, mixed $item = null): ?Response
    {
        if (! $item instanceof RequestItem) {
            return null;
        }

        $gate = Gate::forUser($user);
        $canSee = $gate->allows('viewAsTeam', $item->documentRequest)
            || $gate->allows('representDivision', [$item->documentRequest, $item->unit_division_id]);

        return $canSee ? null : Response::denyAsNotFound();
    }

    /**
     * Mengunggah ke dokumen yang diminta selama belum Diterima. Unggahan setelah tenggat tetap diterima dan ditandai
     * terlambat; unggahan berikutnya menjadi versi baru.
     */
    public function upload(User $user, RequestItem $item): bool
    {
        return $item->is_requested
            && $item->status !== RequestItemStatus::Diterima
            && Gate::forUser($user)->allows('contribute', [$item->documentRequest, $item->unit_division_id]);
    }

    /**
     * Memeriksa dokumen Diunggah yang berkasnya boleh ia buka (US-44), kecuali versi yang ia unggah sendiri. Berkas yang
     * belum dinyatakan bersih oleh pemindai ditolak saat hasil periksa disimpan.
     */
    public function review(User $user, RequestItem $item): bool
    {
        return $item->status === RequestItemStatus::Diunggah
            && $item->file !== null
            && $item->file->currentVersion->uploaded_by !== $user->id
            && Gate::forUser($user)->allows('conduct', $item->documentRequest)
            && Gate::forUser($user)->allows('view', $item->file);
    }

    /**
     * Membuka lagi dokumen yang sudah Diterima (US-45), oleh yang boleh memeriksa isinya.
     */
    public function reopen(User $user, RequestItem $item): bool
    {
        return $item->status === RequestItemStatus::Diterima
            && Gate::forUser($user)->allows('conduct', $item->documentRequest)
            && Gate::forUser($user)->allows('view', $item->file);
    }
}
