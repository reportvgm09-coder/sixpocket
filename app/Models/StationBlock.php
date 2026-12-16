<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['station_id', 'starts_at', 'ends_at', 'reason', 'user_id'])]
class StationBlock extends Model
{
    use HasUlids, RecordsSync;

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }
}
