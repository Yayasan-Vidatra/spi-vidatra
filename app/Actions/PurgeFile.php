<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\File;
use App\Models\FileVersion;
use App\Services\AuditLogger;
use App\Services\FileVersionContent;
use App\Services\RequestItemFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menghapus permanen berkas dari Tempat Sampah (US-13): baris berkas dan versinya serta isinya di disk,
 * termasuk yang dikarantina. Log audit tetap utuh. Hanya lewat tindakan Dewan Pengawas; tidak ada penghapusan
 * otomatis (F-12, Rancangan r2).
 */
class PurgeFile
{
    public function __construct(
        private AuditLogger $auditLogger,
        private FileVersionContent $fileContent,
        private RequestItemFiles $requestItemFiles,
    ) {}

    public function handle(File $file): void
    {
        $paths = DB::transaction(function () use ($file): array {
            $locked = File::onlyTrashed()->lockForUpdate()->findOrFail($file->id);
            $versions = FileVersion::query()->where('file_id', $locked->id);
            $paths = $versions->pluck('storage_path')->all();

            $this->requestItemFiles->recordPurged($locked);
            $locked->forceFill(['current_version_id' => null])->save();
            (clone $versions)->update(['restored_from_version_id' => null]);
            (clone $versions)->delete();
            $locked->forceDelete();

            $this->auditLogger->record(AuditAction::FilePurged, $locked, [
                'name' => $locked->original_name,
                'folder_id' => $locked->folder_id,
                'version_count' => count($paths),
            ]);

            return $paths;
        });

        // Isi dihapus setelah commit; jika gagal, hanya tersisa isi tanpa baris yang tidak bisa diakses aplikasi.
        foreach ($paths as $path) {
            try {
                $this->fileContent->disk()->delete($path);
            } catch (Throwable $exception) {
                Log::warning('Isi berkas yang dihapus permanen gagal dihapus dari disk.', ['path' => $path, 'exception' => $exception]);
            }
        }
    }
}
