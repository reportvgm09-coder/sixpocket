<?php

namespace App\Billing;

use InvalidArgumentException;

/**
 * A discount on a whole bill: a fixed amount, or a whole-number percentage.
 */
final readonly class Discount
{
    private function __construct(public string $type, public int $value) {}

    public static function amount(int $paise): self
    {
        if ($paise <= 0) {
            throw new InvalidArgumentException('A discount must be more than zero.');
        }

        return new self('amount', $paise);
    }

    public static function percent(int $wholePercent): self
    {
        if ($wholePercent < 1 || $wholePercent > 100) {
            throw new InvalidArgumentException('A percentage discount must be between 1 and 100.');
        }

        return new self('percent', $wholePercent);
    }

    public static function from(?string $type, ?int $value): ?self
    {
        return match ($type) {
            'amount' => self::amount((int) $value),
            'percent' => self::percent((int) $value),
            default => null,
        };
    }

    /**
     * The discount in paise on a bill of this size, never more than the bill.
     */
    public function paiseOf(int $subtotalPaise): int
    {
        $paise = $this->type === 'percent'
            ? (int) round($subtotalPaise * $this->value / 100)
            : $this->value;

        return min($paise, $subtotalPaise);
    }
}
