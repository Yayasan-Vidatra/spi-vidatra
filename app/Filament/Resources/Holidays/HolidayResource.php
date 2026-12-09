<?php

namespace App\Filament\Resources\Holidays;

use App\Enums\AuditAction;
use App\Enums\HolidayType;
use App\Filament\Resources\Holidays\Pages\ManageHolidays;
use App\Models\Holiday;
use App\Services\AuditLogger;
use App\Services\SensitiveActionAlerts;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * H-13 Hari Libur (US-29): libur nasional dan cuti bersama untuk hitungan hari kerja tenggat, pengingat, dan eskalasi
 * (F-21). HolidaySeeder tetap mengisi daftar awal; halaman ini untuk koreksi. Diubah langsung oleh Super Admin, tercatat
 * di log, dan memicu peringatan US-23 karena menggeser tenggat dan eskalasi (keputusan Langkah 5).
 */
class HolidayResource extends Resource
{
    protected static ?string $model = Holiday::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Hari Libur';

    protected static ?string $modelLabel = 'hari libur';

    protected static ?string $pluralModelLabel = 'hari libur';

    protected static ?string $slug = 'pengaturan/hari-libur';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('date')->label('Tanggal')->required()->native(false)->displayFormat('d-m-Y')->unique(ignoreRecord: true),
                TextInput::make('description')->label('Keterangan')->required()->maxLength(255),
                Select::make('type')->label('Jenis')->options(collect(HolidayType::cases())->mapWithKeys(fn (HolidayType $type): array => [$type->value => $type->label()])->all())->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')->label('Tanggal')->date('d-m-Y')->sortable(),
                TextColumn::make('description')->label('Keterangan')->searchable(),
                TextColumn::make('type')->label('Jenis')->formatStateUsing(fn (HolidayType $state): string => $state->label()),
            ])
            ->filters([
                SelectFilter::make('year')
                    ->label('Tahun')
                    ->options(fn (): array => Holiday::query()->get()->map(fn (Holiday $holiday): int => $holiday->date->year)->unique()->sortDesc()->mapWithKeys(fn (int $year): array => [$year => $year])->all())
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value']) ? $query : $query->whereYear('date', $data['value'])),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(function (Holiday $record, array $data): Holiday {
                        $before = self::label($record);
                        $record->update($data);
                        self::recordChange(AuditAction::HolidayUpdated, $record, "Hari libur diubah dari {$before} menjadi ".self::label($record).'.', ['from' => $before]);

                        return $record;
                    }),
                DeleteAction::make()
                    ->using(function (Holiday $record): bool {
                        self::recordChange(AuditAction::HolidayDeleted, $record, 'Hari libur '.self::label($record).' dihapus.');

                        return (bool) $record->delete();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageHolidays::route('/'),
        ];
    }

    /**
     * Tercatat di log lalu diperingatkan ke Dewan Pengawas dan tim SPI (US-23).
     *
     * @param  array<string, mixed>  $properties
     */
    public static function recordChange(AuditAction $action, Holiday $holiday, string $summary, array $properties = []): void
    {
        app(AuditLogger::class)->record($action, $holiday, [...$properties, 'holiday' => self::label($holiday)]);
        app(SensitiveActionAlerts::class)->send($action, $summary);
    }

    public static function label(Holiday $holiday): string
    {
        return "{$holiday->date->format('d-m-Y')} ({$holiday->description}, {$holiday->type->label()})";
    }
}
