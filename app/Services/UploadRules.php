<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Jenis berkas dan batas ukuran unggahan (US-09, US-29). Disimpan di tabel settings setelah diubah lewat pengajuan di
 * H-13; sebelum itu memakai nilai bawaan dari config/berkas.php.
 */
class UploadRules
{
    public const string SettingKey = 'unggahan';

    /**
     * Batas atas yang bisa diajukan, tidak melebihi upload_max_filesize PHP (50M) dan client_max_body_size Nginx situs
     * SPI (55M) di README bagian Deploy. Naikkan angka server lebih dulu sebelum menaikkan angka ini.
     */
    public const int CeilingMb = 50;

    public function maxSizeMb(): int
    {
        return (int) ($this->stored()['max_size_mb'] ?? config('berkas.max_size_mb'));
    }

    /**
     * @return list<string>
     */
    public function allowedExtensions(): array
    {
        return $this->stored()['allowed_extensions'] ?? config('berkas.allowed_extensions');
    }

    /**
     * @return array{max_size_mb?: int, allowed_extensions?: list<string>}
     */
    private function stored(): array
    {
        return Setting::query()->find(self::SettingKey)?->value ?? [];
    }
}
