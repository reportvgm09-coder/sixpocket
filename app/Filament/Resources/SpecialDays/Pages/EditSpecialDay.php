<?php

namespace App\Filament\Resources\SpecialDays\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\SpecialDays\SpecialDayResource;
use Filament\Resources\Pages\EditRecord;

class EditSpecialDay extends EditRecord
{
    use LogsChanges;

    protected static string $resource = SpecialDayResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach (['opens_at', 'closes_at'] as $column) {
            $data[$column] = isset($data[$column]) ? substr($data[$column], 0, 5) : null;
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return SpecialDayResource::toStored($data);
    }
}
