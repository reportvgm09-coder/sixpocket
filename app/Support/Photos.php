<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Photos the owner uploads (menu items, receipts): turned upright, at most
 * 800 px wide, saved as WebP on the public disk (admin design, 9.7).
 */
final class Photos
{
    public const MAX_WIDTH = 800;

    public const QUALITY = 80;

    public static function store(UploadedFile|TemporaryUploadedFile $file, string $folder): string
    {
        $path = $file->getRealPath();
        $bytes = $path ? file_get_contents($path) : false;
        $image = $bytes === false ? false : @imagecreatefromstring($bytes);

        if ($image === false) {
            throw ValidationException::withMessages(['photo' => 'That file isn’t a photo we can read. Try a JPEG, PNG or WebP.']);
        }

        $image = self::upright($image, $path);

        if (imagesx($image) > self::MAX_WIDTH) {
            $height = (int) round(imagesy($image) * self::MAX_WIDTH / imagesx($image));
            $image = imagescale($image, self::MAX_WIDTH, max(1, $height), IMG_BICUBIC);
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        imagewebp($image, null, self::QUALITY);
        $webp = (string) ob_get_clean();

        $stored = trim($folder, '/').'/'.Str::random(32).'.webp';
        Storage::disk('public')->put($stored, $webp);

        return $stored;
    }

    /**
     * Phone photos are often stored sideways with an EXIF note saying so.
     */
    private static function upright(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $turn = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $turn === 0 ? $image : (imagerotate($image, $turn, 0) ?: $image);
    }
}
