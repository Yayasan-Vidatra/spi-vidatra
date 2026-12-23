<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\RequestItemStatus;
use App\Enums\ScanStatus;
use App\Models\File;
use App\Models\FileVersion;
use App\Models\RequestItem;
use App\Models\User;
use App\Notifications\RequestItemUploaded;
use Illuminate\Validation\ValidationException;

/**
 * Menjaga baris request_items tetap sesuai dengan berkasnya di ruang permintaan dokumen (US-41 sampai US-43): setiap berkas
 * punya satu baris, dan statusnya mengikuti unggahan, penghapusan, serta pemulihan. Tidak berbuat apa-apa untuk berkas di
 * folder lain. Panggil di dalam transaksi, setelah baris berkas dikunci.
 */
class RequestItemFiles
{
    public const string AcceptedMessage = 'Dokumen ini sudah Diterima SPI, sehingga tidak bisa diganti.';

    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Versi baru menunggu diperiksa. Unggahan bebas mendapat baris sendiri dengan is_requested false.
     */
    public function recordUpload(File $file, FileVersion $version, User $uploader): void
    {
        if (! $file->folder->isRequestFolder()) {
            return;
        }

        // Dibaca dengan kunci, sehingga penerimaan oleh auditor yang baru di-commit tidak tertimpa.
        $item = $this->lockItemOf($file);

        if ($item?->status === RequestItemStatus::Diterima) {
            throw ValidationException::withMessages(['file' => self::AcceptedMessage, 'files' => self::AcceptedMessage]);
        }

        $awaitsReviewer = $item !== null && ($item->is_requested || $item->reviewed_at !== null);
        $item ??= $this->newUnrequestedItem($file);
        $item->forceFill([
            'status' => RequestItemStatus::Diunggah,
            'submitted_at' => now(),
            // Catatan sistem (misalnya berkas terinfeksi) tidak berlaku lagi untuk unggahan baru.
            'system_note' => null,
        ])->save();

        $documentRequest = $item->documentRequest;
        $this->auditLogger->record(AuditAction::RequestItemUploaded, $item, [
            'document_request_id' => $documentRequest->id,
            'unit' => $documentRequest->unit->code,
            'name' => $item->name,
            'requested' => $item->is_requested,
            'file_id' => $file->id,
            'version' => $version->version_number,
            'version_id' => $version->id,
            'late' => $item->isSubmittedLate(),
        ], $uploader);

        // Unggahan bebas tidak memicu surel satu per satu; jumlahnya terlihat di kartu unit dan dasbor.
        $creator = $documentRequest->creator;

        if ($awaitsReviewer && $creator->is_active && ! $creator->is($uploader)) {
            $creator->notify(new RequestItemUploaded($item, $uploader));
        }
    }

    /**
     * Penerimaan yang di-commit setelah halaman dimuat tetap mengunci dokumennya.
     */
    public function ensureNotAccepted(File $file): void
    {
        if ($this->lockItemOf($file)?->status === RequestItemStatus::Diterima) {
            throw ValidationException::withMessages(['file' => self::AcceptedMessage]);
        }
    }

    /**
     * Nama unggahan bebas mengikuti nama berkasnya; nama dokumen yang diminta tetap.
     */
    public function recordRenamed(File $file): void
    {
        RequestItem::query()->where('file_id', $file->id)->where('is_requested', false)->update(['name' => self::nameFor($file)]);
    }

    /**
     * Berkas masuk Tempat Sampah: dokumen yang diminta kembali Menunggu, dan tetap menunjuk berkasnya sampai ada unggahan
     * baru, supaya pemulihan mengembalikannya.
     */
    public function recordTrashed(File $file): void
    {
        $item = $file->folder->isRequestFolder() ? $this->lockItemOf($file) : null;

        if ($item === null) {
            return;
        }

        if ($item->accepted_version_id !== null) {
            throw ValidationException::withMessages(['file' => self::AcceptedMessage]);
        }

        if ($item->is_requested) {
            $item->forceFill(['status' => RequestItemStatus::Menunggu, 'system_note' => null])->save();
        }
    }

    /**
     * Berkas dipulihkan: barisnya kembali ke status sebelum dihapus. Bila dokumennya sudah mendapat berkas lain sementara
     * itu, berkas ini menjadi unggahan bebas.
     */
    public function recordRestored(File $file): void
    {
        if (! $file->folder->isRequestFolder()) {
            return;
        }

        $item = $this->lockItemOf($file) ?? $this->newUnrequestedItem($file);
        $version = $file->currentVersion;
        $isInfected = $version->scan_status === ScanStatus::Terinfeksi;
        $wasReturned = $item->reviewed_at !== null && $item->submitted_at !== null && $item->reviewed_at->greaterThanOrEqualTo($item->submitted_at);

        $item->forceFill([
            'status' => $isInfected || $wasReturned ? RequestItemStatus::PerluPerbaikan : RequestItemStatus::Diunggah,
            'submitted_at' => $item->submitted_at ?? $version->created_at,
            'system_note' => $isInfected ? RequestItem::InfectedSystemNote : null,
        ])->save();
    }

    /**
     * Berkas akan dihapus permanen: baris unggahan bebasnya ikut dihapus, dan dokumen yang diminta tidak lagi menunjuknya.
     */
    public function recordPurged(File $file): void
    {
        $item = $file->folder->isRequestFolder() ? $this->lockItemOf($file) : null;

        match (true) {
            $item === null => null,
            $item->is_requested => $item->forceFill(['file_id' => null])->save(),
            default => $item->delete(),
        };
    }

    /**
     * Nama baris unggahan bebas: nama berkas tanpa ekstensinya.
     */
    public static function nameFor(File $file): string
    {
        return mb_substr(pathinfo($file->original_name, PATHINFO_FILENAME) ?: $file->original_name, 0, 150);
    }

    private function lockItemOf(File $file): ?RequestItem
    {
        return RequestItem::query()->where('file_id', $file->id)->lockForUpdate()->first();
    }

    private function newUnrequestedItem(File $file): RequestItem
    {
        return (new RequestItem(['name' => self::nameFor($file), 'accepted_extensions' => []]))->forceFill([
            'document_request_id' => $file->folder->document_request_id,
            'unit_division_id' => $file->folder->unit_division_id,
            'is_requested' => false,
            'sort_order' => 0,
            'file_id' => $file->id,
        ]);
    }
}
