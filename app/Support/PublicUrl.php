<?php

namespace App\Support;

use App\Hub\HubState;

/**
 * Links that leave the counter (an invoice, a booking page) point at the
 * website, even when made on the club PC, so customers can open them.
 */
final class PublicUrl
{
    public static function to(string $path): string
    {
        if (Mode::isCloud()) {
            return url($path);
        }

        $website = HubState::load()->website ?? (string) config('sixpocket.hub.website');

        return rtrim($website, '/').'/'.ltrim($path, '/');
    }
}
