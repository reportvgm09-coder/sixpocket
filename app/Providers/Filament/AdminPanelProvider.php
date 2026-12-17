<?php

namespace App\Providers\Filament;

use App\Filament\InitialsAvatar;
use App\Http\Middleware\AuthenticateOwner;
use App\Http\Middleware\OnlyInMode;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The owner's pages at /admin: on the website only, for the owner only.
 * Sign-in is the site's own /login page.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('The Six Pocket')
            ->favicon('/favicon.ico')
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->colors(['primary' => Color::hex('#fa026b')])
            ->darkMode(true, isForced: true)
            ->navigationGroups(['Today', 'Money', 'Club', 'People and devices'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                OnlyInMode::class.':cloud',
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ], isPersistent: true)
            ->authMiddleware([AuthenticateOwner::class], isPersistent: true);
    }
}
