<?php

namespace App\Hub;

use Illuminate\Support\Facades\File;

/**
 * The club PC's own app key. The installer carries no key: each PC makes one
 * on its first run and keeps it in the app's folder, so nothing secret ships
 * in the download.
 */
final class LocalAppKey
{
    public static function ensure(string $dir): string
    {
        $file = rtrim($dir, '/\\').DIRECTORY_SEPARATOR.'app.key';

        if (File::exists($file)) {
            $key = trim(File::get($file));
            if (str_starts_with($key, 'base64:') && strlen((string) base64_decode(substr($key, 7), true)) === 32) {
                return $key;
            }
        }

        $key = 'base64:'.base64_encode(random_bytes(32));
        File::ensureDirectoryExists($dir);
        File::put($file, $key);
        @chmod($file, 0600);

        return $key;
    }
}
