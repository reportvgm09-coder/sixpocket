<?php

namespace App\Hub;

use RuntimeException;

/**
 * A row the PC sent that the website won't store. Sync stops at that entry
 * so nothing is applied out of order.
 */
class RefusedRow extends RuntimeException
{
    public function __construct(public readonly int $entryId, string $message)
    {
        parent::__construct($message);
    }
}
