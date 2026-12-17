<?php

namespace App\Filament\Resources\TaxCategories\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\TaxCategories\TaxCategoryResource;
use Filament\Resources\Pages\EditRecord;

class EditTaxCategory extends EditRecord
{
    use LogsChanges;

    protected static string $resource = TaxCategoryResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['rate_percent'] = $data['rate_bp'] === null ? null : $data['rate_bp'] / 100;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return TaxCategoryResource::toStored($data);
    }
}
