<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A date that is closed, or has its own hours, instead of the weekday's.
 */
#[Fillable(['club_id', 'date', 'closed', 'opens_at', 'closes_at', 'note'])]
class SpecialDay extends Model
{
    protected function casts(): array
    {
        return ['date' => 'immutable_date', 'closed' => 'boolean'];
    }
}
