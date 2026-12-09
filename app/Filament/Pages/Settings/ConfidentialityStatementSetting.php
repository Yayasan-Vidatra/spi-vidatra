<?php

namespace App\Filament\Pages\Settings;

use App\Enums\SettingType;
use App\Models\ConfidentialityStatement;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;

/**
 * H-13 Teks pernyataan kerahasiaan (US-03, US-29). Setiap perubahan yang disetujui menjadi versi baru, dan semua
 * pengguna diminta menyetujuinya di permintaan berikutnya.
 */
class ConfidentialityStatementSetting extends SettingChangePage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $navigationLabel = 'Pernyataan Kerahasiaan';

    protected static ?string $title = 'Pernyataan Kerahasiaan';

    protected static ?string $slug = 'pengaturan/pernyataan-kerahasiaan';

    protected static ?int $navigationSort = 5;

    public static function settingType(): SettingType
    {
        return SettingType::Kerahasiaan;
    }

    public function explanation(): string
    {
        $statement = ConfidentialityStatement::current();
        $version = ConfidentialityStatement::query()->count();

        return $statement === null
            ? 'Belum ada teks pernyataan.'
            : "Versi {$version}, berlaku sejak {$statement->created_at->timezone(config('app.business_timezone'))->format('d-m-Y H:i')} WITA, disetujui {$statement->acceptances()->count()} pengguna. Teks disusun SPI (r2 10.3); versi baru diminta disetujui ulang oleh semua pengguna, termasuk yang sedang login.";
    }

    protected function changeFields(): array
    {
        return [
            Textarea::make('body')->label('Teks baru')->required()->maxLength(20000)->rows(16),
        ];
    }

    protected function currentFormData(): array
    {
        return ['body' => ConfidentialityStatement::current()?->body];
    }

    protected function payload(array $data): array
    {
        return ['body' => trim($data['body'])];
    }
}
