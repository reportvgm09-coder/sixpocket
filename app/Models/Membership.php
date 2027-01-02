<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;

/**
 * Someone the club made a member, until the owner ends it. Being made a
 * member again is a new row, so old sign-ins stay signed out.
 */
#[Fillable(['club_id', 'customer_id', 'type', 'credit', 'code_hash', 'code_made_at', 'added_by', 'ended_by', 'ended_at'])]
#[Hidden(['code_hash'])]
class Membership extends Model
{
    use HasUlids, RecordsSync;

    public const MEMBER = 'member';

    public const EXCLUSIVE = 'exclusive';

    /** Their benefits are the client's to name; for now the type is only shown. */
    public const TYPES = [self::MEMBER => 'Member', self::EXCLUSIVE => 'Exclusive'];

    /** Their login code in plain digits, only just after it was made: only a hash is kept. */
    public ?string $newCode = null;

    protected $attributes = ['type' => self::MEMBER, 'credit' => false];

    protected function casts(): array
    {
        return ['credit' => 'boolean', 'code_made_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function label(): string
    {
        return self::TYPES[$this->type] ?? self::TYPES[self::MEMBER];
    }

    /** Gives them a new login code to save: read it from $newCode and pass it on. */
    public function drawCode(): static
    {
        $this->newCode = sprintf('%06d', random_int(0, 999999));

        // Always later than the last one, even when the PC's clock is off.
        $after = $this->code_made_at?->addSecond();

        return $this->fill([
            'code_hash' => Hash::make($this->newCode),
            'code_made_at' => $after?->isFuture() ? $after : now()->toImmutable(),
        ]);
    }

    /** The one that counts: the oldest not ended, for someone who still has a number. */
    public static function current(Club $club, Customer $customer): ?self
    {
        return $customer->phone === null ? null : self::where('club_id', $club->id)
            ->where('customer_id', $customer->id)->whereNull('ended_at')
            ->orderBy('created_at')->orderBy('id')->first();
    }

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
