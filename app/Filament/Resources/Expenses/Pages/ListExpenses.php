<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Filament\Resources\ExpenseCategories\ExpenseCategoryResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListExpenses extends ListRecords
{
    protected static string $resource = ExpenseResource::class;

    /**
     * The total of what the filters show, at the top (admin design, 7.3).
     */
    public function getSubheading(): ?string
    {
        $query = $this->getFilteredTableQuery();
        $count = (clone $query)->count();

        return $count === 0 ? 'No expenses for these filters.'
            : Money::format((int) (clone $query)->sum('amount_paise')).' in '.$count.' '.($count === 1 ? 'expense' : 'expenses');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('categories')->label('Categories')->color('gray')->url(ExpenseCategoryResource::getUrl()),
            CreateAction::make(),
        ];
    }
}
