<?php

namespace App\Filament\Pages\Settings;

use App\Enums\Classification;
use App\Enums\SettingType;
use App\Models\FolderTemplate;
use App\Services\SettingChanges;
use BackedEnum;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * H-13 Templat subfolder penugasan (US-29, r2 9.1). Templat 02 Permintaan Dokumen dan 04 Bukti Unit ditandai untuk
 * modul permintaan dokumen: namanya boleh diubah, tetapi tidak bisa dihapus dan penandanya tidak bisa diubah.
 */
class FolderTemplateSetting extends SettingChangePage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static ?string $navigationLabel = 'Templat Subfolder';

    protected static ?string $title = 'Templat Subfolder';

    protected static ?string $slug = 'pengaturan/templat-subfolder';

    protected static ?int $navigationSort = 3;

    public static function settingType(): SettingType
    {
        return SettingType::Templat;
    }

    public function explanation(): string
    {
        return 'Subfolder ini dibuat otomatis untuk setiap penugasan baru; penugasan yang sudah ada tidak berubah. Templat yang dipakai modul permintaan dokumen atau sudah dipakai penugasan tidak bisa dihapus.';
    }

    protected function changeFields(): array
    {
        $markedIds = FolderTemplate::query()->whereNotNull('purpose')->pluck('id')->all();

        return [
            Repeater::make('templates')
                ->label('Templat (urutan di sini menjadi urutan subfolder)')
                ->schema([
                    Hidden::make('id'),
                    TextInput::make('name')
                        ->label('Nama')
                        ->required()
                        ->maxLength(255)
                        ->helperText(fn (Get $get): ?string => in_array((int) $get('id'), $markedIds, true) ? 'Dipakai modul permintaan dokumen; tidak bisa dihapus.' : null),
                    TextInput::make('description')->label('Keterangan')->maxLength(255),
                    Select::make('default_classification')
                        ->label('Klasifikasi bawaan')
                        ->options(collect(Classification::cases())->mapWithKeys(fn (Classification $classification): array => [$classification->value => $classification->label()])->all())
                        ->default(Classification::Internal->value)
                        ->required(),
                ])
                ->columns(3)
                ->reorderable()
                ->deletable()
                ->addActionLabel('Tambah templat')
                ->minItems(1),
        ];
    }

    protected function currentFormData(): array
    {
        return ['templates' => app(SettingChanges::class)->current(SettingType::Templat)];
    }

    protected function payload(array $data): array
    {
        return ['templates' => array_values(array_map(fn (array $template): array => [
            'id' => blank($template['id'] ?? null) ? null : (int) $template['id'],
            'name' => trim($template['name']),
            'description' => blank($template['description'] ?? null) ? null : trim($template['description']),
            'default_classification' => $template['default_classification'],
        ], $data['templates']))];
    }
}
