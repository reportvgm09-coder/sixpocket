<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Who did what, and when, on the counter.
 */
#[Fillable(['club_id', 'user_id', 'action', 'subject_type', 'subject_id', 'data', 'created_at'])]
class Activity extends Model
{
    use HasUlids, RecordsSync;

    public const UPDATED_AT = null;

    protected $table = 'activity_log';

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public static function record(string $action, Model $subject, ?User $by, array $data = []): void
    {
        static::create([
            'club_id' => $subject->club_id ?? $subject->bill?->club_id ?? Club::current()->id,
            'user_id' => $by?->id,
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'data' => $data ?: null,
        ]);
    }
}
