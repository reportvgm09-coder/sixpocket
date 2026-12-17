<?php

namespace App\Filament\Resources\Rates\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\Rates\RateResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditRate extends EditRecord
{
    use LogsChanges;

    protected static string $resource = RateResource::class;

    public function getTitle(): string|Htmlable
    {
        return RateResource::label($this->record);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $data + ['rupees_per_hour' => intdiv((int) $data['paise_per_hour'], 100)];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['paise_per_hour'] = (int) $data['rupees_per_hour'] * 100;
        unset($data['rupees_per_hour']);

        return $data;
    }
}
