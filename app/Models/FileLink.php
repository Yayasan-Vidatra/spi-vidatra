<?php

namespace App\Models;

use App\Enums\RequestItemStatus;
use Database\Factories\FileLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tautan di folder penugasan ke satu versi dokumen unit yang sudah Diterima (US-51, US-52). Berkasnya tidak disalin, dan
 * versinya tidak berubah sampai auditor memperbaruinya. Semua kolom diisi eksplisit oleh aplikasi; tidak ada mass assignment.
 */
class FileLink extends Model
{
    /** @use HasFactory<FileLinkFactory> */
    use HasFactory;

    /**
     * Folder penugasan tempat tautan ini tampil.
     *
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * Dokumen asalnya di ruang permintaan unit.
     *
     * @return BelongsTo<File, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    /**
     * Versi yang dipilih saat ditautkan.
     *
     * @return BelongsTo<FileVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(FileVersion::class, 'file_version_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Dokumennya sedang dibuka lagi untuk diperbaiki unit (US-45).
     */
    public function isDocumentReopened(): bool
    {
        return $this->file->requestItem->status !== RequestItemStatus::Diterima;
    }

    /**
     * Versi yang Diterima sesudah versi tautan ini, bila ada.
     */
    public function newerAcceptedVersion(): ?FileVersion
    {
        $item = $this->file->requestItem;

        return $item->status === RequestItemStatus::Diterima && $item->accepted_version_id !== $this->file_version_id
            ? $item->acceptedVersion
            : null;
    }

    /**
     * Rincian untuk log audit, tetap terbaca setelah tautannya dilepas.
     *
     * @return array<string, mixed>
     */
    public function auditProperties(): array
    {
        $item = $this->file->requestItem;

        return [
            'name' => $item->name,
            'unit' => $item->documentRequest->unit->code,
            'folder_id' => $this->folder_id,
            'file_id' => $this->file_id,
            'version' => $this->version->version_number,
            'version_id' => $this->file_version_id,
        ];
    }
}
