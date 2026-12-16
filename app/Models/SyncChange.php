<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A change on the website that a club's PC needs to fetch. Its id is the
 * PC's cursor.
 */
#[Fillable(['club_id', 'table_name', 'row_id', 'op', 'created_at'])]
class SyncChange extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'sync_changes';

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
