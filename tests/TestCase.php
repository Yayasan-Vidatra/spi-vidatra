<?php

namespace Tests;

use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Peran, unit, templat folder, dan folder umum adalah data baku, jadi diisi sekali
     * saat basis data uji dimigrasi.
     */
    protected bool $seed = true;

    protected string $seeder = ReferenceDataSeeder::class;

    private static ?string $encryptionKeyPath = null;

    private static ?string $temporaryDirectory = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Kunci enkripsi berkas Rahasia khusus test, dibuat sekali per proses di folder sementara (US-12).
        config(['berkas.encryption.key_path' => self::encryptionKeyPath()]);

        // Folder sementara pembaca watermark per proses, agar tes paralel tidak melihat salinan milik proses lain.
        config(['berkas.read_only.temporary_directory' => self::temporaryDirectory()]);
    }

    private static function encryptionKeyPath(): string
    {
        if (self::$encryptionKeyPath === null) {
            self::$encryptionKeyPath = tempnam(sys_get_temp_dir(), 'berkas-kunci');
            file_put_contents(self::$encryptionKeyPath, base64_encode(random_bytes(32)));
            register_shutdown_function(fn () => @unlink(self::$encryptionKeyPath));
        }

        return self::$encryptionKeyPath;
    }

    private static function temporaryDirectory(): string
    {
        if (self::$temporaryDirectory === null) {
            self::$temporaryDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'baca-saja-'.uniqid(more_entropy: true);
            register_shutdown_function(fn () => @rmdir(self::$temporaryDirectory));
        }

        return self::$temporaryDirectory;
    }
}
