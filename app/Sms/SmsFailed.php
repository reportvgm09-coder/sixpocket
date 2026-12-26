<?php

namespace App\Sms;

use RuntimeException;

/**
 * An SMS that didn't go, or may not have. The reason never holds the key, the
 * code or the number.
 */
final class SmsFailed extends RuntimeException
{
    /**
     * @param  bool  $everyone  false when it is about this one number
     */
    public function __construct(public readonly string $reason, public readonly bool $everyone = true)
    {
        parent::__construct($reason);
    }
}
