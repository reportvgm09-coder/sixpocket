<?php

namespace App\Filament\Resources\Stations\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\Stations\StationResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

class EditStation extends EditRecord
{
    use LogsChanges;

    protected static string $resource = StationResource::class;

    public function getTitle(): string|Htmlable
    {
        return $this->record->name;
    }

    /**
     * Switching off a table with upcoming bookings asks first; the bookings
     * stay and the counter flags them for staff to move.
     */
    protected function getSaveFormAction(): Action
    {
        $action = parent::getSaveFormAction();
        $count = StationResource::upcoming($this->record)->count();

        if ($count === 0) {
            return $action;
        }

        return $action->submit(null)->action('save')
            ->requiresConfirmation(fn () => $this->record->active && ! ($this->data['active'] ?? true))
            ->modalHeading('Switch '.$this->record->name.' off?')
            ->modalDescription(($count === 1 ? 'Its upcoming booking stays' : "Its {$count} upcoming bookings stay").'. The counter flags them so staff can move them to another table or call the customer.')
            ->modalSubmitActionLabel('Switch off');
    }
}
