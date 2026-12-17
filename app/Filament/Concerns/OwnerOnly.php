<?php

namespace App\Filament\Concerns;

use App\Models\User;
use App\Support\Mode;
use Filament\Facades\Filament;

/**
 * Every owner page checks the login itself, so a Livewire request made
 * straight to a page is refused like the page.
 */
trait OwnerOnly
{
    public static function canAccess(array $parameters = []): bool
    {
        $user = auth()->user();

        return Mode::isCloud() && $user instanceof User && $user->canAccessPanel(Filament::getPanel('admin'));
    }
}
