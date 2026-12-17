<?php

namespace App\Filament\Resources\ExpenseCategories\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\ExpenseCategories\ExpenseCategoryResource;
use Filament\Resources\Pages\EditRecord;

class EditExpenseCategory extends EditRecord
{
    use LogsChanges;

    protected static string $resource = ExpenseCategoryResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }
}
