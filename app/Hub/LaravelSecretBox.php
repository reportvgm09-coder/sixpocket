<?php

namespace App\Hub;

use Illuminate\Support\Facades\Crypt;

final class LaravelSecretBox implements SecretBox
{
    public function encrypt(string $value): string
    {
        return Crypt::encryptString($value);
    }

    public function decrypt(string $value): string
    {
        return Crypt::decryptString($value);
    }
}
