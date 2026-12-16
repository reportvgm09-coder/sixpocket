<?php

namespace App\Hub;

use RuntimeException;

/**
 * The website answered and said no (a 4xx answer).
 */
class HubRefused extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $error,
        string $message,
        public readonly ?string $field = null,
    ) {
        parent::__construct($message !== '' ? $message : "The website refused the request ({$status}).");
    }
}
