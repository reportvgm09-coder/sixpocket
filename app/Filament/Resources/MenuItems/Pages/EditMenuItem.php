<?php

namespace App\Filament\Resources\MenuItems\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\MenuItems\MenuItemResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Storage;

class EditMenuItem extends EditRecord
{
    use LogsChanges {
        afterSave as logChanges;
    }

    protected static string $resource = MenuItemResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return MenuItemResource::toForm($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return MenuItemResource::toStored($data);
    }

    /**
     * A replaced or removed photo is deleted, so old ones don't pile up.
     */
    protected function afterSave(): void
    {
        if ($this->record->wasChanged('photo_path')) {
            $previous = $this->record->getPrevious()['photo_path'] ?? null;
            if ($previous) {
                Storage::disk('public')->delete($previous);
            }
        }

        $this->logChanges();
    }
}
