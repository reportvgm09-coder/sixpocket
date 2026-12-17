<?php

namespace App\Filament\Resources\MenuItems\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\MenuItems\MenuItemResource;
use App\Models\Club;
use Filament\Resources\Pages\CreateRecord;

class CreateMenuItem extends CreateRecord
{
    use LogsChanges;

    protected static string $resource = MenuItemResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return MenuItemResource::toStored($data) + ['club_id' => Club::current()->id];
    }
}
