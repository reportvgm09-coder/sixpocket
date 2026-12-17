<?php

namespace App\Http\Middleware;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Models\Contracts\FilamentUser;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Filament's sign-in check, with the site's own sign-in page and a plain
 * message for staff who open the owner pages.
 */
class AuthenticateOwner extends Authenticate
{
    public const REFUSED = 'You don’t have access to the owner pages.';

    protected function authenticate($request, array $guards): void
    {
        $guard = Filament::auth();

        if (! $guard->check()) {
            $this->unauthenticated($request, $guards);

            return; /** @phpstan-ignore-line */
        }

        $this->auth->shouldUse(Filament::getAuthGuard());
        $user = $guard->user();

        // runs ahead of the panel's other middleware, so it signs out a switched-off login itself
        if ($user instanceof User && ($why = EnsureClubMember::refusal($request, $user))) {
            throw new HttpResponseException(EnsureClubMember::signOut($request, $why));
        }

        abort_unless($user instanceof FilamentUser && $user->canAccessPanel(Filament::getCurrentOrDefaultPanel()), 403, self::REFUSED);
    }

    protected function redirectTo($request): ?string
    {
        return route('login');
    }
}
