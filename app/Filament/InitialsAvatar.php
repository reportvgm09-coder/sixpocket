<?php

namespace App\Filament;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The owner's initials on a pink circle, drawn here. Filament's default
 * fetches avatars from an outside service, which would send names to it.
 */
class InitialsAvatar implements AvatarProvider
{
    public function get(Model $record): string
    {
        $name = trim((string) ($record->name ?? ''));
        $initials = Str::upper(collect(preg_split('/\s+/', $name) ?: [])->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('')) ?: '?';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><circle cx="32" cy="32" r="32" fill="#fa026b"/>'
            .'<text x="32" y="33" text-anchor="middle" dominant-baseline="middle" font-family="system-ui,sans-serif" font-size="26" font-weight="700" fill="#fff">'
            .e($initials).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
