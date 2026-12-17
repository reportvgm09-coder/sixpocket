<?php

namespace App\Filament\Resources\MenuCategories\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\MenuCategories\MenuCategoryResource;
use App\Models\Club;
use Filament\Resources\Pages\CreateRecord;

class CreateMenuCategory extends CreateRecord
{
    use LogsChanges;

    protected static string $resource = MenuCategoryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ['club_id' => Club::current()->id, 'sort' => (int) ($data['sort'] ?? 0)] + $data;
    }
}
