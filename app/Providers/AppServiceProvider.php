<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        Gate::define('use-owner-pages', fn (User $user) => $user->roleIn(Club::current()) === Role::Owner);
    }
}
