<?php

namespace App\Filament\Resources\Stations\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\Stations\StationResource;
use App\Models\Club;
use App\Models\Station;
use Filament\Resources\Pages\CreateRecord;

class CreateStation extends CreateRecord
{
    use LogsChanges;

    protected static string $resource = StationResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $club = Club::current();

        return $data + [
            'club_id' => $club->id,
            'sort' => (int) Station::where('club_id', $club->id)->max('sort') + 1,
        ];
    }
}
