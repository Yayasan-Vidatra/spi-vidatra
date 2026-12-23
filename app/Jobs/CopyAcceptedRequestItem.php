<?php

namespace App\Jobs;

use App\Actions\AddFileVersion;
use App\Enums\AuditAction;
use App\Enums\FolderPurpose;
use App\Models\File;
use App\Models\Folder;
use App\Models\RequestItem;
use App\Services\AuditLogger;
use App\Services\Encryption\FileCipher;
use App\Services\FileVersionContent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Menyalin versi yang diterima ke "04 Bukti Unit" penugasan terkait (US-17), bernama "<kode unit> - <nama dokumen>.<ext>"
 * dengan akhiran " (2)", " (3)" bila nama itu sudah dipakai. Dokumen yang diterima ulang (US-45) menjadi versi baru pada
 * salinan yang sama. Label salinan mengikuti folder 04, isinya dienkripsi bila perlu, lalu dipindai ulang lewat alur biasa.
 * Aman dijalankan berulang: versi yang sudah disalin tidak disalin lagi, dan permintaan tanpa penugasan dilewati. Selama
 * belum berhasil, slot tetap Diterima dengan keterangan "salinan ke 04 tertunda". Log penyalinan mencatat asal-usulnya:
 * permintaan, PIC pengunggah versi yang diterima, dan auditor yang menerima, beserta nama mereka saat itu.
 */
class CopyAcceptedRequestItem implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 120, 600, 1800];

    public int $timeout = 60;

    public function __construct(public RequestItem $item) {}

    public function handle(FileVersionContent $content, AddFileVersion $addFileVersion, AuditLogger $auditLogger, FileCipher $cipher): void
    {
        $item = RequestItem::query()
            ->with(['documentRequest.batch.assignment', 'documentRequest.unit', 'file', 'evidenceFile', 'acceptedVersion.uploader', 'reviewer'])
            ->find($this->item->id);

        if ($item === null || ! $item->isEvidenceCopyPending()) {
            return;
        }

        $folder = $item->documentRequest->batch->assignment->standardFolder(FolderPurpose::BuktiUnit)
            ?? throw new RuntimeException('Penugasan ini tidak punya folder 04 Bukti Unit.');
        $source = $item->acceptedVersion
            ?? throw new RuntimeException('Slot Diterima tanpa versi yang diterima.');

        // Salinan mewarisi label folder 04 (US-07); enkripsinya mengikuti label itu (US-12).
        $file = $item->evidenceFile ?? (new File)->forceFill([
            'folder_id' => $folder->id,
            'classification' => $folder->classification,
            'created_by' => $item->reviewed_by,
        ]);
        $file->setRelation('folder', $file->exists ? $file->folder : $folder);
        $encrypt = $file->requiresEncryption();

        if ($encrypt && ! $cipher->isAvailable()) {
            throw new RuntimeException('Kunci enkripsi berkas Rahasia belum terpasang; salinan ke 04 Bukti Unit belum bisa dibuat.');
        }

        $storedName = (string) Str::uuid();
        $storagePath = 'versi/'.$storedName;
        $content->write($storagePath, $content->read($source), $encrypt);

        $copyContent = [
            'stored_name' => $storedName,
            'storage_path' => $storagePath,
            'size' => $source->size,
            'mime_type' => $source->mime_type,
            'sha256' => $source->sha256,
            'is_encrypted' => $encrypt,
        ];

        try {
            $copied = DB::transaction(fn (): bool => $this->store($item, $file, $file->folder, $copyContent, $addFileVersion, $auditLogger));
        } catch (Throwable $exception) {
            $content->disk()->delete($storagePath);

            throw $exception;
        }

        if (! $copied) {
            $content->disk()->delete($storagePath);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Penyalinan slot yang diterima ke 04 Bukti Unit gagal; slot tetap Diterima dengan salinan tertunda.', [
            'request_item_id' => $this->item->id,
            'exception' => $exception,
        ]);
    }

    /**
     * @param  array{stored_name: string, storage_path: string, size: int, mime_type: string, sha256: string, is_encrypted: bool}  $content
     */
    private function store(RequestItem $item, File $file, Folder $folder, array $content, AddFileVersion $addFileVersion, AuditLogger $auditLogger): bool
    {
        $locked = RequestItem::query()->lockForUpdate()->findOrFail($item->id);

        // Job yang berjalan dua kali, atau dokumennya sudah dibuka lagi atau diterima ulang sejak isinya dibaca.
        if (! $locked->isEvidenceCopyPending() || $locked->accepted_version_id !== $item->accepted_version_id) {
            return false;
        }

        // Kunci folder 04 agar dua salinan bersamaan tidak memilih nama yang sama.
        Folder::query()->lockForUpdate()->findOrFail($folder->id);

        $isNewCopy = ! $file->exists;
        $name = File::availableName($folder->id, $isNewCopy ? $item->evidenceFileName() : $this->nameWithExtensionOf($file, $item), $file->id);
        $file->forceFill(['original_name' => $name])->save();
        $version = $addFileVersion->handle($file, $item->reviewer, $content);

        $locked->forceFill([
            'evidence_file_id' => $file->id,
            'evidence_version_id' => $item->accepted_version_id,
            'evidence_copy_pending_since' => null,
        ])->save();

        $auditLogger->record($isNewCopy ? AuditAction::FileUploaded : AuditAction::FileVersionAdded, $file, [
            'name' => $name,
            'folder_id' => $folder->id,
            'version' => $version->version_number,
            'version_id' => $version->id,
            'size' => $version->size,
            'mime_type' => $version->mime_type,
            'sha256' => $version->sha256,
            'encrypted' => $version->is_encrypted,
            'request_item_id' => $item->id,
            'copied_from_version_id' => $item->accepted_version_id,
        ]);

        $auditLogger->record(AuditAction::RequestItemCopiedToEvidence, $locked, [
            'document_request_id' => $item->document_request_id,
            'name' => $item->name,
            'source_file_id' => $item->file_id,
            'source_version_id' => $item->accepted_version_id,
            'evidence_file_id' => $file->id,
            'evidence_name' => $name,
            'folder_id' => $folder->id,
            'evidence_version' => $version->version_number,
            'request' => $item->documentRequest->batch->name,
            'source_uploaded_by' => $item->acceptedVersion->uploaded_by,
            'source_uploader_name' => $item->acceptedVersion->uploader->name,
            'accepted_by' => $item->reviewed_by,
            'accepted_by_name' => $item->reviewer->name,
        ]);

        return true;
    }

    /**
     * Nama salinan yang sudah ada, dengan ekstensi versi yang baru diterima.
     */
    private function nameWithExtensionOf(File $evidence, RequestItem $item): string
    {
        return pathinfo($evidence->original_name, PATHINFO_FILENAME).'.'.strtolower(pathinfo($item->file->original_name, PATHINFO_EXTENSION));
    }
}
