<?php

namespace App\Filament\Resources\MenuItems\Pages;

use App\Filament\Resources\MenuCategories\MenuCategoryResource;
use App\Filament\Resources\MenuItems\MenuItemResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMenuItems extends ListRecords
{
    protected static string $resource = MenuItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('categories')->label('Categories')->color('gray')->url(MenuCategoryResource::getUrl()),
            CreateAction::make(),
        ];
    }
}
