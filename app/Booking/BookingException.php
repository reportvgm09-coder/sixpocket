<?php

namespace App\Booking;

use RuntimeException;

/**
 * A booking that can't be made or changed, with a message for the customer
 * or staff member. The reason is one of: taken, limit, blocked, invalid or
 * closed. The field names the input at fault, when there is one.
 */
final class BookingException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly ?string $field = null,
    ) {
        parent::__construct($message);
    }

    public static function invalid(?string $field, string $message): self
    {
        return new self('invalid', $message, $field);
    }
}
