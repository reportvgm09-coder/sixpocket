<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Something staff asked the club PC to do from the website.
 */
#[Fillable(['id', 'club_id', 'user_id', 'name', 'input', 'status', 'error', 'result', 'answered_at', 'sent_at'])]
class CounterRequest extends Model
{
    use HasUlids;

    public const WAITING = 'waiting';

    /** The PC was given it; only the PC can say what became of it. */
    public const TAKEN = 'taken';

    public const DONE = 'done';

    public const REFUSED = 'refused';

    /** The PC never took it, and never will. */
    public const EXPIRED = 'expired';

    protected function casts(): array
    {
        return ['input' => 'array', 'result' => 'array', 'answered_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function isPending(): bool
    {
        return in_array($this->status, [self::WAITING, self::TAKEN], true);
    }
}
