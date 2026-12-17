<?php

namespace App\Filament\Resources\ExpenseCategories\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\ExpenseCategories\ExpenseCategoryResource;
use App\Models\Club;
use Filament\Resources\Pages\CreateRecord;

class CreateExpenseCategory extends CreateRecord
{
    use LogsChanges;

    protected static string $resource = ExpenseCategoryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ['club_id' => Club::current()->id, 'sort' => (int) ($data['sort'] ?? 0), 'hidden' => (bool) ($data['hidden'] ?? false)] + $data;
    }
}
