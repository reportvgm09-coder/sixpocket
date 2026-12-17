<?php

namespace App\Filament\Resources\SpecialDays\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\SpecialDays\SpecialDayResource;
use App\Models\Club;
use Filament\Resources\Pages\CreateRecord;

class CreateSpecialDay extends CreateRecord
{
    use LogsChanges;

    protected static string $resource = SpecialDayResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return SpecialDayResource::toStored($data) + ['club_id' => Club::current()->id];
    }
}
