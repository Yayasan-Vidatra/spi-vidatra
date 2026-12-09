<?php

namespace App\Filament\Resources\Units;

use App\Enums\AuditAction;
use App\Filament\Resources\Units\Pages\ManageUnits;
use App\Models\Share;
use App\Models\Unit;
use App\Services\AuditLogger;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * H-13 Unit (US-29): diubah langsung oleh Super Admin dan tercatat di log (keputusan Langkah 5). Kode unit tidak bisa
 * diubah setelah dibuat; unit yang sudah punya PIC, penugasan, permintaan, atau berbagi tidak bisa dihapus.
 */
class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Unit';

    protected static ?string $modelLabel = 'unit';

    protected static ?string $pluralModelLabel = 'unit';

    protected static ?string $slug = 'pengaturan/unit';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Kode')
                    ->helperText('Tidak bisa diubah setelah unit dibuat.')
                    ->required()
                    ->maxLength(10)
                    ->alphaDash()
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit'),
                TextInput::make('name')
                    ->label('Nama')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('picUsers'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->sortable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('pic_users_count')->label('PIC aktif'),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(function (Unit $record, array $data): Unit {
                        $before = $record->name;
                        $record->update(['name' => $data['name']]);

                        if ($before !== $record->name) {
                            app(AuditLogger::class)->record(AuditAction::UnitUpdated, $record, ['code' => $record->code, 'from' => $before, 'to' => $record->name]);
                        }

                        return $record;
                    }),
                DeleteAction::make()
                    ->visible(fn (Unit $record): bool => ! self::isInUse($record))
                    ->using(function (Unit $record): bool {
                        app(AuditLogger::class)->record(AuditAction::UnitDeleted, $record, $record->only(['code', 'name']));

                        return (bool) $record->delete();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUnits::route('/'),
        ];
    }

    private static function isInUse(Unit $unit): bool
    {
        return $unit->users()->exists()
            || $unit->assignments()->exists()
            || $unit->documentRequests()->exists()
            || Share::query()->where('recipient_unit_id', $unit->id)->exists();
    }
}
