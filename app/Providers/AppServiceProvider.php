<?php

namespace App\Providers;

use App\Enums\Role;
use App\Http\Middleware\EnsureClubMember;
use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Livewire's own requests get the same club check as the page.
        Livewire::addPersistentMiddleware([EnsureClubMember::class]);

        Gate::define('use-owner-pages', fn (User $user) => $user->roleIn(Club::current()) === Role::Owner);
    }
}
