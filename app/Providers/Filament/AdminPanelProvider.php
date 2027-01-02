<?php

namespace App\Providers\Filament;

use App\Filament\InitialsAvatar;
use App\Filament\Pages\Charts;
use App\Filament\Pages\GstReport;
use App\Filament\Pages\Home;
use App\Filament\Pages\Takings;
use App\Filament\Resources\Bills\Pages\ListBills;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Resources\CashCounts\Pages\ListCashCounts;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Http\Middleware\AuthenticateOwner;
use App\Http\Middleware\OnlyInMode;
use App\Models\Club;
use App\Reports\PcFreshness;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The owner's pages at /admin: on the website only, for the owner only.
 * Sign-in is the site's own /login page.
 */
class AdminPanelProvider extends PanelProvider
{
    /** Pages that show money: they warn when the club PC is behind (admin design, 5). */
    public const MONEY_PAGES = [
        Home::class, Charts::class, Takings::class, GstReport::class, ListExpenses::class, ListCashCounts::class,
        ListBills::class, ViewBill::class, ListBookings::class, ViewBooking::class,
        ListCustomers::class, ViewCustomer::class,
    ];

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
            ->navigationItems([
                NavigationItem::make('Tables')->group('Today')->sort(2)->url(fn () => route('counter')),
            ])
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
            ])
            // Livewire requests already run the web group's session and cookie
            // middleware; running them again starts a fresh session and signs
            // the owner out. Only the mode and sign-in checks are re-run.
            ->persistentMiddleware([OnlyInMode::class.':cloud'])
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => app(Vite::class)(['resources/css/admin.css', 'resources/js/admin.js'])->toHtml())
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): View => view('filament.freshness', ['notice' => PcFreshness::notice(Club::current(), now())]),
                scopes: self::MONEY_PAGES,
            )
            ->authMiddleware([AuthenticateOwner::class], isPersistent: true);
    }
}
