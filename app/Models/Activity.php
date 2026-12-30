<?php

namespace App\Models;

use App\Support\Money;
use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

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

    /** Where the work now being logged was asked from, when not the counter. */
    private static ?string $from = null;

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function askedFrom(string $from, callable $work): mixed
    {
        self::$from = $from;
        try {
            return $work();
        } finally {
            self::$from = null;
        }
    }

    public static function record(string $action, Model $subject, ?User $by, array $data = []): void
    {
        $data += self::$from === null ? [] : ['from' => self::$from];

        static::create([
            'club_id' => $subject->club_id ?? $subject->bill?->club_id ?? Club::current()->id,
            'user_id' => $by?->id,
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'data' => $data ?: null,
        ]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * What the entry was about, as the owner would name it: the invoice
     * number, the booking code, the table, the login.
     */
    public function subjectLabel(): ?string
    {
        $subject = $this->subject;

        return match (true) {
            $subject === null => null,
            $subject instanceof Bill => $subject->invoice_number ? 'Bill '.$subject->invoice_number : 'Open bill',
            $subject instanceof Booking => 'Booking '.$subject->code,
            $subject instanceof PlaySession => $subject->station?->name,
            $subject instanceof Rate => $subject->label(),
            $subject instanceof Hub => 'Club PC '.$subject->name,
            $subject instanceof SpecialDay => $subject->date?->format('j M Y'),
            $subject instanceof Membership => $subject->customer?->displayName(),
            isset($subject->name) => (string) $subject->name,
            default => Str::headline(class_basename($subject)),
        };
    }

    /**
     * The details kept with the entry, in one line.
     */
    public function details(): ?string
    {
        $parts = [];
        foreach ($this->data ?? [] as $key => $value) {
            $value = is_array($value) ? implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $value)) : (is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value);
            // Amounts are stored in paise and read in rupees.
            if (str_ends_with((string) $key, '_paise') && is_numeric($value)) {
                $key = substr((string) $key, 0, -6);
                $value = Money::format((int) $value);
            }
            $parts[] = str_replace('_', ' ', (string) $key).': '.$value;
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * "bill.discount_set" → "Bill discount set".
     */
    public static function actionLabel(string $action): string
    {
        return ucfirst(str_replace(['.', '_'], ' ', $action));
    }
}
