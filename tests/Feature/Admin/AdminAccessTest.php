<?php

use App\Filament\Pages\Home;
use App\Http\Middleware\AuthenticateOwner;
use App\Models\User;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(fn () => Carbon::setTestNow(ist('2026-12-10 15:00')));

it('sends a guest to the sign-in page', function () {
    $this->get('/admin')->assertRedirect('/login');
});

it('lets the owner in', function () {
    owner();

    $this->get('/admin')->assertOk()->assertSee('The Six Pocket');
});

it('refuses staff with a plain message', function () {
    $this->actingAs(User::factory()->staff(readyClub())->create())
        ->get('/admin')
        ->assertForbidden()
        ->assertSee('You don’t have access to the owner pages.');
});

it('refuses staff calling a panel page directly', function () {
    $staff = User::factory()->staff(readyClub())->create();

    Livewire::actingAs($staff)->test(Home::class)->assertForbidden();
});

it('signs out a switched-off owner', function () {
    owner()->update(['active' => false]);

    $this->get('/admin')->assertRedirect('/login');
    $this->assertGuest();
});

it('has no owner pages on the club PC', function () {
    owner();
    pcState();

    $this->get('/admin')->assertNotFound();
});

it('sends the owner to the counter after signing in on the club PC', function () {
    $club = readyClub();
    User::factory()->owner($club)->create(['email' => 'owner@example.com', 'password' => 'chalk-and-cue']);
    pcState();

    $this->post('/login', ['login' => 'owner@example.com', 'password' => 'chalk-and-cue'])
        ->assertRedirect('/counter');
});

it('draws the owner\'s avatar itself, without sending their name anywhere', function () {
    owner()->update(['name' => 'Rahul Mehta']);

    $this->get('/admin')->assertOk()->assertDontSee('ui-avatars.com');
});

it('re-runs only the sign-in checks on Livewire requests, not the session and cookie middleware', function () {
    // Running StartSession and EncryptCookies a second time on a Livewire
    // request starts a fresh session, so saving a form signed the owner out.
    $persistent = Livewire::getPersistentMiddleware();

    expect($persistent)->toContain(AuthenticateOwner::class)
        ->not->toContain(StartSession::class)
        ->not->toContain(EncryptCookies::class)
        ->not->toContain(AddQueuedCookiesToResponse::class)
        ->not->toContain(PreventRequestForgery::class);
});
