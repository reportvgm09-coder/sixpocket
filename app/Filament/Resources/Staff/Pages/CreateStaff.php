<?php

namespace App\Filament\Resources\Staff\Pages;

use App\Filament\Concerns\LogsChanges;
use App\Filament\Resources\Staff\StaffResource;
use App\Models\Club;
use App\Models\User;
use App\Sync\SyncRecorder;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateStaff extends CreateRecord
{
    use LogsChanges;

    protected static string $resource = StaffResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $club = Club::current();
        $user = User::create(StaffResource::toStored($data) + ['active' => true]);
        $user->clubs()->attach($club, ['role' => $data['role']]);
        SyncRecorder::membership($user, $club);

        return $user;
    }
}
