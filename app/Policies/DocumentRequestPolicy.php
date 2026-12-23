<?php

namespace App\Policies;

use App\Enums\Classification;
use App\Enums\DocumentRequestStatus;
use App\Enums\RequestItemStatus;
use App\Models\DocumentRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Hak atas ruang satu unit di permintaan dokumen (US-40, PRD r3 Bagian 5). FolderPolicy, FilePolicy, dan
 * RequestItemPolicy menurunkan aturannya dari sini. Yang tidak berhak mendapat 404.
 */
class DocumentRequestPolicy
{
    /**
     * SQL counterpart: DocumentRequest::scopeVisibleTo().
     */
    public function view(User $user, DocumentRequest $documentRequest): Response
    {
        $canView = $this->viewAsTeam($user, $documentRequest)
            || $this->viewAsReader($user, $documentRequest)
            || $documentRequest->divisions->contains(fn ($division): bool => $this->representDivision($user, $documentRequest, $division->id));

        return $canView ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Isi semua bidang sebagai pengawas atau tim SPI; ruang Rahasia hanya untuk yang punya akses Rahasia.
     */
    public function viewAsTeam(User $user, DocumentRequest $documentRequest): bool
    {
        return Gate::forUser($user)->allows('viewAsTeam', $documentRequest->batch)
            && ($documentRequest->folder->classification !== Classification::Rahasia
                || Gate::forUser($user)->allows('accessConfidential', $documentRequest->batch));
    }

    /**
     * Pengurus Yayasan memantau semua bidang, kecuali ruang Rahasia (US-48). Nama dan status saja; isi berkasnya hanya lewat
     * FilePolicy::readShared.
     */
    public function viewAsReader(User $user, DocumentRequest $documentRequest): bool
    {
        return $user->isRequestReader() && $documentRequest->folder->classification !== Classification::Rahasia;
    }

    /**
     * PIC unit ini untuk bidang itu: pemegang bidangnya, atau kepala unit untuk semua bidang (US-37).
     */
    public function representDivision(User $user, DocumentRequest $documentRequest, ?int $unitDivisionId): bool
    {
        return $user->isUnitPic()
            && $user->unit_id === $documentRequest->unit_id
            && ($user->representsWholeUnit() || $user->divisions->contains('id', $unitDivisionId));
    }

    /**
     * Membuat folder dan mengunggah di satu bidang: tim SPI yang mengurus permintaannya, dan PIC bidang itu.
     */
    public function contribute(User $user, DocumentRequest $documentRequest, ?int $unitDivisionId): bool
    {
        return ! $documentRequest->batch->isReadOnly()
            && ($this->conduct($user, $documentRequest) || $this->representDivision($user, $documentRequest, $unitDivisionId));
    }

    /**
     * Mengurus ruang ini sebagai tim SPI, misalnya memeriksa dokumennya.
     */
    public function conduct(User $user, DocumentRequest $documentRequest): bool
    {
        return Gate::forUser($user)->allows('conduct', $documentRequest->batch) && $this->viewAsTeam($user, $documentRequest);
    }

    /**
     * Menandai unit selesai: ruang yang punya dokumen tertunggak di daftarnya selesai sendiri saat semuanya Diterima.
     */
    public function complete(User $user, DocumentRequest $documentRequest): bool
    {
        return $documentRequest->status === DocumentRequestStatus::Terbuka
            && $this->conduct($user, $documentRequest)
            && ! $documentRequest->requestedItems()->where('status', '!=', RequestItemStatus::Diterima)->exists();
    }
}
