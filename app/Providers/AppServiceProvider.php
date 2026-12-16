<?php

namespace App\Providers;

use App\Enums\Role;
use App\Http\Middleware\EnsureClubMember;
use App\Hub\HttpHubTransport;
use App\Hub\HubTransport;
use App\Hub\LaravelSecretBox;
use App\Hub\SecretBox;
use App\Models\Club;
use App\Models\User;
use App\Support\IndianMobile;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(HubTransport::class, HttpHubTransport::class);
        $this->app->bind(SecretBox::class, LaravelSecretBox::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The privacy notice is a plain view route; it names the club.
        View::composer('site.privacy', fn ($view) => $view->with('club', Club::current()));

        // Livewire's own requests get the same club check as the page.
        Livewire::addPersistentMiddleware([EnsureClubMember::class]);

        // Online bookings: about 10 tries an hour per address, and 6 per
        // mobile number from any address (design, section 13).
        RateLimiter::for('bookings', function (Request $request) {
            $tooMany = fn () => response()->json([
                'error' => 'throttled',
                'message' => 'Too many tries. Please wait a few minutes or call us.',
            ], 429);
            $phone = IndianMobile::normalize((string) $request->input('phone', ''));

            return array_filter([
                Limit::perHour(10)->by('booking-ip:'.$request->ip())->response($tooMany),
                $phone ? Limit::perHour(6)->by('booking-phone:'.$phone)->response($tooMany) : null,
            ]);
        });

        // The club PC: pairing tries per address, and every signed-in request
        // per PC (local hub design, security).
        RateLimiter::for('hub-pair', fn (Request $request) => Limit::perMinute(10)->by('hub-pair:'.$request->ip()));
        RateLimiter::for('hub', fn (Request $request) => Limit::perMinute(120)->by('hub:'.$request->attributes->get('hub')?->id));

        Gate::define('use-owner-pages', fn (User $user) => $user->roleIn(Club::current()) === Role::Owner);
    }
}
