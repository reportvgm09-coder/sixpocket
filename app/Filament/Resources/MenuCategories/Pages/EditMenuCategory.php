<?php

namespace App\Filament\Resources\MenuCategories\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\MenuCategories\MenuCategoryResource;
use Filament\Resources\Pages\EditRecord;

class EditMenuCategory extends EditRecord
{
    use LogsChanges;

    protected static string $resource = MenuCategoryResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }
}
