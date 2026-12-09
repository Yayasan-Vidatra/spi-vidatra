<?php

namespace App\Filament\Resources\Units\Pages;

use App\Enums\AuditAction;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Unit;
use App\Services\AuditLogger;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageUnits extends ManageRecords
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah unit')
                ->using(function (array $data): Unit {
                    $unit = Unit::query()->create($data);
                    app(AuditLogger::class)->record(AuditAction::UnitCreated, $unit, $unit->only(['code', 'name']));

                    return $unit;
                }),
        ];
    }
}
