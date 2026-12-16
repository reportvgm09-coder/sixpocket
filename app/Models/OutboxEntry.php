<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A change on the club PC waiting to be sent to the website.
 */
#[Fillable(['table_name', 'row_id', 'op', 'row', 'created_at'])]
class OutboxEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'sync_outbox';

    protected function casts(): array
    {
        return ['row' => 'array', 'created_at' => 'datetime'];
    }
}
