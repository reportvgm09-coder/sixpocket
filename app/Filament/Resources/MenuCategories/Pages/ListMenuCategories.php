<?php

namespace App\Filament\Resources\MenuCategories\Pages;

use App\Filament\Resources\MenuCategories\MenuCategoryResource;
use App\Filament\Resources\MenuItems\MenuItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMenuCategories extends ListRecords
{
    protected static string $resource = MenuCategoryResource::class;

    public function getBreadcrumbs(): array
    {
        return [MenuItemResource::getUrl() => 'Café menu', 'Categories'];
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
