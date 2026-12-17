<?php

namespace App\Filament\Resources\Staff\Pages;

use App\Filament\Resources\Staff\StaffResource;
use App\Models\Activity;
use App\Models\Club;
use App\Models\User;
use App\Sync\SyncRecorder;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * @property User $record
 */
class EditStaff extends EditRecord
{
    protected static string $resource = StaffResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['role'] = $this->record->roleIn(Club::current())?->value;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        $club = Club::current();
        $record->update(StaffResource::toStored($data));
        $fields = array_values(array_diff(array_keys($record->getChanges()), ['updated_at']));

        if ($record->roleIn($club)?->value !== $data['role']) {
            $record->clubs()->updateExistingPivot($club->id, ['role' => $data['role']]);
            SyncRecorder::membership($record, $club);
            $fields[] = 'role';
        }

        if ($fields !== []) {
            Activity::record('user.changed', $record, auth()->user(), ['fields' => $fields]);
        }

        return $record;
    }
}
