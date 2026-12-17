<?php

namespace App\Filament\Concerns;

use App\Models\Activity;
use Illuminate\Support\Str;

/**
 * For create and edit pages: logs each change in the activity log, with the
 * owner as the one who made it.
 */
trait LogsChanges
{
    protected function afterCreate(): void
    {
        Activity::record($this->logName().'.added', $this->record, auth()->user());
    }

    protected function afterSave(): void
    {
        $fields = array_values(array_diff(array_keys($this->record->getChanges()), ['updated_at']));

        if ($fields !== []) {
            Activity::record($this->logName().'.changed', $this->record, auth()->user(), ['fields' => $fields]);
        }
    }

    protected function logName(): string
    {
        return Str::snake(class_basename($this->record));
    }
}
