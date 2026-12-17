<?php

namespace App\Filament\Resources\ExpenseCategories\Pages;

use App\Filament\Resources\ExpenseCategories\ExpenseCategoryResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListExpenseCategories extends ListRecords
{
    protected static string $resource = ExpenseCategoryResource::class;

    public function getBreadcrumbs(): array
    {
        return [ExpenseResource::getUrl() => 'Expenses', 'Categories'];
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
