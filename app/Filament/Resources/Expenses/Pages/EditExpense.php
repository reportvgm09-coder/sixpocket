<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\Expenses\ExpenseResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Storage;

class EditExpense extends EditRecord
{
    use LogsChanges {
        afterSave as logChanges;
    }

    protected static string $resource = ExpenseResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['rupees'] = intdiv((int) $data['amount_paise'], 100);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ExpenseResource::toStored($data);
    }

    protected function afterSave(): void
    {
        if ($this->record->wasChanged('photo_path') && ($previous = $this->record->getPrevious()['photo_path'] ?? null)) {
            Storage::disk('public')->delete($previous);
        }

        $this->logChanges();
    }
}
