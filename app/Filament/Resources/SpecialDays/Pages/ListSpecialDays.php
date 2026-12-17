<?php

namespace App\Filament\Resources\SpecialDays\Pages;

use App\Filament\Resources\SpecialDays\SpecialDayResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSpecialDays extends ListRecords
{
    protected static string $resource = SpecialDayResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
