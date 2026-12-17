<?php

namespace App\Filament\Resources\TaxCategories\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\TaxCategories\TaxCategoryResource;
use App\Models\Club;
use Filament\Resources\Pages\CreateRecord;

class CreateTaxCategory extends CreateRecord
{
    use LogsChanges;

    protected static string $resource = TaxCategoryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return TaxCategoryResource::toStored($data) + ['club_id' => Club::current()->id];
    }
}
