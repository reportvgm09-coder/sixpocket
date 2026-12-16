<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A date that is closed, or has its own hours, instead of the weekday's.
 */
#[Fillable(['club_id', 'date', 'closed', 'opens_at', 'closes_at', 'note'])]
class SpecialDay extends Model
{
    use RecordsSync;

    protected function casts(): array
    {
        return ['date' => 'immutable_date', 'closed' => 'boolean'];
    }
}
