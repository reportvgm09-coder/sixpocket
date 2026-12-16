<?php

namespace App\Hub;

use Native\Desktop\Facades\System;
use RuntimeException;

/**
 * The counter token, locked with Windows' own protection for this user
 * (Electron's safeStorage), so a copied database file is no use elsewhere.
 */
final class NativeSecretBox implements SecretBox
{
    public function encrypt(string $value): string
    {
        return System::encrypt($value) ?? throw new RuntimeException('Windows could not lock the counter token.');
    }

    public function decrypt(string $value): string
    {
        return System::decrypt($value) ?? throw new RuntimeException('Windows could not unlock the counter token.');
    }
}
