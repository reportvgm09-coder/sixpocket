<?php

namespace App\Support;

/**
 * Where this copy of the app runs: the website ("cloud") or the club PC ("hub").
 */
final class Mode
{
    public static function isHub(): bool
    {
        return config('sixpocket.mode') === 'hub';
    }

    public static function isCloud(): bool
    {
        return ! self::isHub();
    }
}
