<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Models\Club;
use App\Models\Expense;
use Filament\Resources\Pages\CreateRecord;

class CreateExpense extends CreateRecord
{
    use LogsChanges;

    protected static string $resource = ExpenseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ExpenseResource::toStored($data) + [
            'club_id' => Club::current()->id,
            'recorded_by' => auth()->id(),
            'source' => Expense::PANEL,
        ];
    }
}
