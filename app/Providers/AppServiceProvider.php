<?php

namespace App\Providers;

use App\Enums\Role;
use App\Http\Middleware\EnsureClubMember;
use App\Hub\HttpHubTransport;
use App\Hub\HubTransport;
use App\Hub\LaravelSecretBox;
use App\Hub\LocalAppKey;
use App\Hub\NativeSecretBox;
use App\Hub\SecretBox;
use App\Lights\RelayBoard;
use App\Lights\TasmotaBoard;
use App\Members\CurrentMember;
use App\Models\Club;
use App\Models\User;
use App\Printing\NativePrinters;
use App\Printing\Printers;
use App\Sms\Fast2Sms;
use App\Sms\Sms;
use App\Support\IndianMobile;
use App\Support\Mode;
use App\WhatsApp\CloudApi;
use App\WhatsApp\WhatsApp;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $this->app->bind(Printers::class, NativePrinters::class);
        $this->app->bind(RelayBoard::class, TasmotaBoard::class);
        $this->app->bind(SecretBox::class, LaravelSecretBox::class);
        $this->app->bind(WhatsApp::class, CloudApi::class);
        $this->app->bind(Sms::class, Fast2Sms::class);

        // The desktop app on the club PC: its own app key, made on first run,
        // and the counter token locked by Windows.
        if (config('nativephp-internal.running')) {
            if (blank(config('app.key'))) {
                $dir = config('sixpocket.hub.user_data_path') ?: storage_path('app');
                config(['app.key' => LocalAppKey::ensure($dir)]);
            }
            $this->app->bind(SecretBox::class, NativeSecretBox::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (Mode::isHub()) {
            $this->sqliteForTheClubPc();
        }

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
            $phone = CurrentMember::get($request)?->customer->phone
                ?? IndianMobile::normalize((string) $request->input('phone', ''));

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

    /**
     * On the club PC the counter window and the sync write to one SQLite file
     * at once: each transaction takes the write lock as it starts, and a
     * writer waits up to 5 seconds for the other instead of failing. The
     * desktop app's own connection is made before this runs, so it is
     * reconnected with these settings (never mid-transaction).
     */
    private function sqliteForTheClubPc(): void
    {
        foreach (config('database.connections') as $name => $connection) {
            if (($connection['driver'] ?? null) !== 'sqlite') {
                continue;
            }

            config([
                "database.connections.{$name}.transaction_mode" => 'IMMEDIATE',
                "database.connections.{$name}.busy_timeout" => 5000,
                "database.connections.{$name}.journal_mode" => ($connection['database'] ?? '') === ':memory:' ? null : 'wal',
            ]);

            if (array_key_exists($name, DB::getConnections()) && DB::connection($name)->transactionLevel() === 0) {
                DB::purge($name);
            }
        }
    }
}
