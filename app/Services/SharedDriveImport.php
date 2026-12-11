<?php

namespace App\Services;

use App\Actions\StoreFileUpload;
use App\Enums\AuditAction;
use App\Enums\FolderPurpose;
use App\Models\Assignment;
use App\Models\File;
use App\Models\FileVersion;
use App\Models\Folder;
use App\Models\User;
use App\Rules\AllowedFileContent;
use App\Services\Encryption\ConfidentialFileEncryption;
use App\Services\Encryption\FileCipher;
use FilesystemIterator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Impor isi Shared Drive sementara dari folder ekspor yang diserahkan Kepala SPI (Rancangan r2 9.3, Langkah 6b). Jalur
 * struktur 9.1 dipetakan ke penugasan (dicocokkan dengan kode) dan subfolder bakunya, isi 02 Permintaan Dokumen ke
 * 04 Bukti Unit/<nama subfolder permintaan>/, Regulasi dan Pedoman serta Templat ke folder umum. Setiap berkas lewat
 * jalur unggah biasa (jenis dari isi, batas ukuran, ClamAV, enkripsi Rahasia) dan tercatat sebagai berkas.diimpor
 * dengan hash sebelum dan sesudah. Berkas yang sudah diimpor (nama dan SHA-256 sama) dilewati, sehingga aman diulang.
 */
class SharedDriveImport
{
    public const string Imported = 'diimpor';

    public const string WillImport = 'akan-diimpor';

    public const string AlreadyImported = 'sudah-ada';

    /**
     * Status yang tidak perlu ditinjau lagi.
     *
     * @var list<string>
     */
    public const array CompleteStatuses = [self::Imported, self::WillImport, self::AlreadyImported];

    private const int MaxFileNameLength = 255;

    private const int MaxFolderNameLength = 100;

    /**
     * @var array<string, Folder|null> subfolders found or created during this run, by parent id and name
     */
    private array $subfolders = [];

    public function __construct(
        private StoreFileUpload $storeFileUpload,
        private FileVersionContent $fileContent,
        private FileCipher $cipher,
        private AuditLogger $auditLogger,
        private UploadRules $uploadRules,
    ) {}

    /**
     * Import every file below the export folder, or only plan it when dry-running.
     *
     * @param  array<string, array{sha256: string|null, md5: string|null}>  $manifest  relative path → hashes
     * @return list<array{source_path: string, target: string, status: string, hash_before_source: string, hash_before: string, sha256_export: string, sha256_after: string, scan_status: string, note: string}>
     */
    public function run(string $exportDirectory, User $uploader, array $manifest, bool $dryRun): array
    {
        $this->subfolders = [];
        $rows = [];

        foreach ($this->exportFiles($exportDirectory) as $relativePath => $absolutePath) {
            $rows[] = $this->importFile($relativePath, $absolutePath, $uploader, $manifest[$relativePath] ?? null, $dryRun);
        }

        foreach (array_keys(array_diff_key($manifest, array_flip(array_column($rows, 'source_path')))) as $relativePath) {
            $rows[] = $this->row($relativePath, '', 'tidak-ada-di-ekspor', note: 'Tercantum di manifest tetapi tidak ada di folder ekspor.');
        }

        return $rows;
    }

    /**
     * @param  array{sha256: string|null, md5: string|null}|null  $hashes
     * @return array{source_path: string, target: string, status: string, hash_before_source: string, hash_before: string, sha256_export: string, sha256_after: string, scan_status: string, note: string}
     */
    private function importFile(string $relativePath, string $absolutePath, User $uploader, ?array $hashes, bool $dryRun): array
    {
        $sha256 = hash_file('sha256', $absolutePath);
        [$hashSource, $hashBefore, $hashProblem] = $this->hashBefore($absolutePath, $sha256, $hashes);
        $row = fn (string $target, string $status, string $note = '', string $sha256After = '', string $scanStatus = ''): array => $this->row(
            $relativePath, $target, $status, $hashSource, $hashBefore, $sha256, $sha256After, $scanStatus, trim(($hashSource === 'drive-md5' ? '' : 'tanpa hash asal. ').$note),
        );

        $destination = $this->destination(explode('/', $relativePath));

        if (is_string($destination)) {
            return $row('', $destination);
        }

        ['parent' => $parent, 'subfolders' => $subfolderNames, 'target' => $target] = $destination;
        $name = File::normalizeName(basename($relativePath));

        if ($hashProblem !== null) {
            return $row($target, 'hash-asal-tidak-cocok', $hashProblem);
        }

        if ($parent->assignment?->isClosed()) {
            return $row($target, 'penugasan-ditutup', 'Penugasan sudah ditutup; buka kembali lewat H-09 atau tangani manual.');
        }

        $refusal = $this->refusal($absolutePath, $name, $subfolderNames, $parent, $uploader);

        if ($refusal !== null) {
            return $row($target, 'ditolak', $refusal);
        }

        $folder = $this->existingSubfolder($parent, $subfolderNames);
        $existing = $folder === null ? null : File::query()->where('folder_id', $folder->id)->where('original_name', $name)->first();

        if ($existing !== null) {
            $sameVersion = $existing->versions()->where('sha256', $sha256)->first();

            return $sameVersion === null
                ? $row($target, 'bentrok', 'Sudah ada berkas dengan nama sama tetapi isi berbeda; tidak diimpor.')
                : $row($target, self::AlreadyImported, '', $this->storedHash($sameVersion), $sameVersion->scan_status->value);
        }

        if ($dryRun) {
            return $row($target, self::WillImport);
        }

        $folder ??= $this->createSubfolders($parent, $subfolderNames, $uploader);

        try {
            $version = $this->storeFileUpload->handle($uploader, $folder, new UploadedFile($absolutePath, $name, null, null, true), [
                'source' => 'impor:shared-drive',
                'source_path' => $relativePath,
                'hash_before_source' => $hashSource,
                'hash_before' => $hashBefore,
            ]);
        } catch (ValidationException $exception) {
            return $row($target, 'ditolak', implode(' ', $exception->validator->errors()->all()));
        }

        $sha256After = $this->storedHash($version);

        return $sha256After === $sha256
            ? $row($target, self::Imported, '', $sha256After, $version->refresh()->scan_status->value)
            : $row($target, 'hash-tidak-cocok', 'Isi tersimpan berbeda dengan berkas ekspor.', $sha256After, $version->refresh()->scan_status->value);
    }

    /**
     * MD5 dari Drive diutamakan karena berasal dari Drive sendiri; berkas ekspor harus cocok dengannya. Tanpa MD5, SHA-256
     * manifest Kepala SPI dicocokkan; tanpa keduanya, hash dihitung dari berkas ekspor.
     *
     * @param  array{sha256: string|null, md5: string|null}|null  $hashes
     * @return array{0: string, 1: string, 2: string|null}
     */
    private function hashBefore(string $absolutePath, string $sha256, ?array $hashes): array
    {
        if (filled($hashes['md5'] ?? null)) {
            $md5 = hash_file('md5', $absolutePath);

            return ['drive-md5', $hashes['md5'], $md5 === $hashes['md5'] ? null : "MD5 berkas ekspor ({$md5}) tidak sama dengan MD5 dari Drive."];
        }

        if (filled($hashes['sha256'] ?? null)) {
            return ['manifest-sha256', $hashes['sha256'], $sha256 === $hashes['sha256'] ? null : 'SHA-256 berkas ekspor tidak sama dengan manifest.'];
        }

        return ['dihitung-dari-ekspor', $sha256, null];
    }

    /**
     * Folder tujuan untuk jalur relatif, atau status laporan bila jalurnya bukan struktur 9.1 yang dikenal.
     *
     * @param  list<string>  $parts
     * @return array{parent: Folder, subfolders: list<string>, target: string}|string
     */
    private function destination(array $parts): array|string
    {
        $directories = array_slice($parts, 0, -1);

        if (in_array($directories[0] ?? null, ['Regulasi dan Pedoman', 'Templat'], true)) {
            $general = Folder::query()->whereNull('assignment_id')->whereNull('parent_id')->whereNull('archived_at')->where('name', $directories[0])->first();

            return $general === null ? 'folder-umum-tidak-ada' : $this->target($general, array_slice($directories, 1), $directories[0]);
        }

        if (($directories[0] ?? null) === 'Arsip') {
            return 'arsip';
        }

        if (count($directories) < 3 || preg_match('/^\d{4}$/', $directories[0]) !== 1) {
            return 'jalur-tidak-dikenal';
        }

        [$year, $code, $standardName] = $directories;
        $assignment = Assignment::query()->where('code', $code)->where('year', (int) $year)->first();

        if ($assignment === null) {
            return 'penugasan-tidak-dikenal';
        }

        $standard = $assignment->folders()->whereNull('parent_id')->where('name', $standardName)->with('template')->first();

        if ($standard === null) {
            return 'subfolder-tidak-dikenal';
        }

        // Folder 02 di aplikasi berisi slot permintaan; dokumen yang sudah diserahkan unit menjadi bukti di 04.
        if ($standard->template?->purpose === FolderPurpose::PermintaanDokumen) {
            $evidence = $assignment->standardFolder(FolderPurpose::BuktiUnit);

            return $evidence === null ? 'subfolder-tidak-dikenal' : $this->target($evidence, array_slice($directories, 3), "{$code}/{$evidence->name}");
        }

        return $this->target($standard, array_slice($directories, 3), "{$code}/{$standard->name}");
    }

    /**
     * @param  list<string>  $subfolders
     * @return array{parent: Folder, subfolders: list<string>, target: string}
     */
    private function target(Folder $parent, array $subfolders, string $label): array
    {
        return ['parent' => $parent, 'subfolders' => $subfolders, 'target' => implode('/', [$label, ...$subfolders])];
    }

    /**
     * Pemeriksaan jalur unggah biasa (StoreFileRequest) untuk berkas di folder ekspor, ditambah hak membuat subfolder.
     *
     * @param  list<string>  $subfolderNames
     */
    private function refusal(string $absolutePath, string $name, array $subfolderNames, Folder $parent, User $uploader): ?string
    {
        if ($name === '' || mb_strlen($name) > self::MaxFileNameLength) {
            return 'Nama berkas kosong atau lebih dari '.self::MaxFileNameLength.' karakter.';
        }

        foreach ($subfolderNames as $subfolderName) {
            if (trim($subfolderName) === '' || mb_strlen($subfolderName) > self::MaxFolderNameLength) {
                return 'Nama subfolder kosong atau lebih dari '.self::MaxFolderNameLength.' karakter.';
            }
        }

        $folder = $this->existingSubfolder($parent, $subfolderNames);
        $permission = $folder === null ? Gate::forUser($uploader)->allows('createSubfolder', $parent) : Gate::forUser($uploader)->allows('uploadFile', $folder);

        if (! $permission) {
            return 'Pengunggah tidak boleh mengunggah ke folder ini.';
        }

        $maxSizeMb = $this->uploadRules->maxSizeMb();
        $validator = Validator::make(
            ['berkas' => new UploadedFile($absolutePath, $name, null, null, true)],
            ['berkas' => ['bail', 'file', 'max:'.($maxSizeMb * 1024), app(AllowedFileContent::class)]],
            ['berkas.max' => "Ukuran berkas melebihi batas {$maxSizeMb} MB.", 'berkas.file' => 'Berkas tidak bisa dibaca.'],
            ['berkas' => $name],
        );

        if ($validator->fails()) {
            return implode(' ', $validator->errors()->all());
        }

        $encrypted = ($folder ?? $parent)->isWithinConfidential() || ($folder !== null && $this->storeFileUpload->willBeEncrypted($folder, $name));

        return $encrypted && ! $this->cipher->isAvailable() ? ConfidentialFileEncryption::KeyMissingMessage : null;
    }

    /**
     * @param  list<string>  $names
     */
    private function existingSubfolder(Folder $parent, array $names): ?Folder
    {
        $folder = $parent;

        foreach ($names as $name) {
            $key = "{$folder->id}/{$name}";
            $folder = $this->subfolders[$key] ??= Folder::query()->where('parent_id', $folder->id)->whereNull('archived_at')->where('name', $name)->first();

            if ($folder === null) {
                unset($this->subfolders[$key]);

                return null;
            }
        }

        return $folder;
    }

    /**
     * Subfolder baru mewarisi label induknya dan tercatat seperti subfolder yang dibuat di aplikasi.
     *
     * @param  list<string>  $names
     */
    private function createSubfolders(Folder $parent, array $names, User $uploader): Folder
    {
        $folder = $parent;

        foreach ($names as $name) {
            $folder = $this->subfolders["{$folder->id}/{$name}"] ??= DB::transaction(function () use ($folder, $name, $uploader): Folder {
                $existing = Folder::query()->where('parent_id', $folder->id)->whereNull('archived_at')->where('name', $name)->lockForUpdate()->first();

                if ($existing !== null) {
                    return $existing;
                }

                $subfolder = (new Folder)->forceFill([
                    'assignment_id' => $folder->assignment_id,
                    'parent_id' => $folder->id,
                    'name' => $name,
                    'classification' => $folder->classification,
                    'is_locked' => false,
                    'created_by' => $uploader->id,
                ]);
                $subfolder->save();

                $this->auditLogger->record(AuditAction::FolderCreated, $subfolder, [
                    'name' => $name,
                    'parent_id' => $folder->id,
                    'classification' => $folder->classification->value,
                    'source' => 'impor:shared-drive',
                ], $uploader);

                return $subfolder;
            });
        }

        return $folder;
    }

    /**
     * SHA-256 isi asli yang tersimpan di disk berkas, dihitung ulang (didekripsi untuk isi Rahasia).
     */
    private function storedHash(FileVersion $version): string
    {
        $context = hash_init('sha256');

        foreach ($this->fileContent->read($version) as $chunk) {
            hash_update($context, $chunk);
        }

        return hash_final($context);
    }

    /**
     * Berkas di bawah folder ekspor, urut jalur relatif dengan pemisah "/". Tautan simbolik tidak diikuti.
     *
     * @return array<string, string>
     */
    private function exportFiles(string $exportDirectory): array
    {
        if (! is_dir($exportDirectory)) {
            throw new RuntimeException("Folder ekspor {$exportDirectory} tidak ditemukan.");
        }

        $root = rtrim(str_replace('\\', '/', (string) realpath($exportDirectory)), '/');
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && ! $file->isLink()) {
                $path = str_replace('\\', '/', $file->getPathname());
                $files[substr($path, strlen($root) + 1)] = $path;
            }
        }

        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * @return array{source_path: string, target: string, status: string, hash_before_source: string, hash_before: string, sha256_export: string, sha256_after: string, scan_status: string, note: string}
     */
    private function row(string $sourcePath, string $target, string $status, string $hashBeforeSource = '', string $hashBefore = '', string $sha256Export = '', string $sha256After = '', string $scanStatus = '', string $note = ''): array
    {
        return [
            'source_path' => $sourcePath,
            'target' => $target,
            'status' => $status,
            'hash_before_source' => $hashBeforeSource,
            'hash_before' => $hashBefore,
            'sha256_export' => $sha256Export,
            'sha256_after' => $sha256After,
            'scan_status' => $scanStatus,
            'note' => $note,
        ];
    }
}
