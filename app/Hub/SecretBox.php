<?php

namespace App\Hub;

/**
 * Keeps the PC's token unreadable at rest.
 */
interface SecretBox
{
    public function encrypt(string $value): string;

    public function decrypt(string $value): string;
}
