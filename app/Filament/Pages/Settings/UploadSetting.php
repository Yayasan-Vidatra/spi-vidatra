<?php

namespace App\Filament\Pages\Settings;

use App\Enums\SettingType;
use App\Services\FileTypeDetector;
use App\Services\UploadRules;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;

/**
 * H-13 Jenis berkas dan batas ukuran unggahan (US-09, US-29). Jenis hanya dari yang bisa diperiksa isinya oleh
 * FileTypeDetector; batas ukuran paling besar UploadRules::CeilingMb sesuai batas server.
 */
class UploadSetting extends SettingChangePage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?string $navigationLabel = 'Jenis dan Ukuran Berkas';

    protected static ?string $title = 'Jenis dan Ukuran Berkas';

    protected static ?string $slug = 'pengaturan/jenis-berkas';

    protected static ?int $navigationSort = 4;

    public static function settingType(): SettingType
    {
        return SettingType::Unggahan;
    }

    public function explanation(): string
    {
        return 'Berlaku untuk semua unggahan di folder dan slot permintaan dokumen. Batas ukuran paling besar '.UploadRules::CeilingMb.' MB, sesuai batas unggahan PHP dan Nginx di server; menaikkannya perlu perubahan server lebih dulu.';
    }

    protected function changeFields(): array
    {
        return [
            TextInput::make('max_size_mb')->label('Batas ukuran per berkas (MB)')->integer()->required()->minValue(1)->maxValue(UploadRules::CeilingMb),
            CheckboxList::make('allowed_extensions')
                ->label('Jenis berkas yang diizinkan')
                ->options(collect(FileTypeDetector::knownExtensions())->mapWithKeys(fn (string $extension): array => [$extension => strtoupper($extension)])->all())
                ->columns(4)
                ->required(),
        ];
    }

    protected function currentFormData(): array
    {
        $rules = app(UploadRules::class);

        return ['max_size_mb' => $rules->maxSizeMb(), 'allowed_extensions' => $rules->allowedExtensions()];
    }

    protected function payload(array $data): array
    {
        // Urutan jenis mengikuti FileTypeDetector agar daftar di formulir unggah selalu sama.
        return [
            'max_size_mb' => (int) $data['max_size_mb'],
            'allowed_extensions' => array_values(array_intersect(FileTypeDetector::knownExtensions(), $data['allowed_extensions'])),
        ];
    }
}
