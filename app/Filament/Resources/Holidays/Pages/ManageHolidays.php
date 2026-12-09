<?php

namespace App\Filament\Resources\Holidays\Pages;

use App\Enums\AuditAction;
use App\Filament\Resources\Holidays\HolidayResource;
use App\Models\Holiday;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageHolidays extends ManageRecords
{
    protected static string $resource = HolidayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah hari libur')
                ->using(function (array $data): Holiday {
                    $holiday = Holiday::query()->create($data);
                    HolidayResource::recordChange(AuditAction::HolidayCreated, $holiday, 'Hari libur '.HolidayResource::label($holiday).' ditambahkan.');

                    return $holiday;
                }),
        ];
    }
}
