<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The usual hours for one weekday. A closing time at or before the opening
 * time means the night runs past midnight.
 */
#[Fillable(['club_id', 'weekday', 'opens_at', 'closes_at', 'closed'])]
class OpeningHour extends Model
{
    protected function casts(): array
    {
        return ['weekday' => 'integer', 'closed' => 'boolean'];
    }
}
