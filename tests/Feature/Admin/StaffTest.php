<?php

use App\Auth\SignOutEverywhere;
use App\Filament\Resources\Staff\Pages\CreateStaff;
use App\Filament\Resources\Staff\Pages\EditStaff;
use App\Filament\Resources\Staff\Pages\ListStaff;
use App\Models\Activity;
use App\Models\Club;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\InProcessTransport;

beforeEach(fn () => Carbon::setTestNow(ist('2026-12-10 15:00')));

/**
 * A new request: nothing remembered from the last one but the session.
 */
function nextRequest(): void
{
    app('auth')->forgetGuards();
}

it('adds a staff login with a password the owner sets', function () {
    owner();

    Livewire::test(CreateStaff::class)
        ->fillForm(['name' => 'Ravi', 'phone' => '98765 11111', 'role' => 'staff', 'password' => 'chalk-and-cue'])
        ->call('create')
        ->assertHasNoFormErrors();

    $ravi = User::where('phone', '+919876511111')->first();
    expect($ravi)->not->toBeNull()
        ->and($ravi->roleIn(Club::current())?->value)->toBe('staff')
        ->and(Activity::where('action', 'user.added')->where('subject_id', $ravi->id)->exists())->toBeTrue();

    $this->post('/logout');
    nextRequest();
    $this->post('/login', ['login' => '98765 11111', 'password' => 'chalk-and-cue'])->assertRedirect('/counter');
});

it('needs a mobile number or an email, and a password of 8 or more', function () {
    owner();

    Livewire::test(CreateStaff::class)
        ->fillForm(['name' => 'Ravi', 'role' => 'staff', 'password' => 'short'])
        ->call('create')
        ->assertHasFormErrors(['phone', 'password']);

    Livewire::test(CreateStaff::class)
        ->fillForm(['name' => 'Ravi', 'phone' => '12345', 'role' => 'staff', 'password' => 'chalk-and-cue'])
        ->call('create')
        ->assertHasFormErrors(['phone']);
});

it('refuses a mobile number another login already has', function () {
    owner();
    User::factory()->staff(Club::current())->create(['phone' => '+919876511111']);

    Livewire::test(CreateStaff::class)
        ->fillForm(['name' => 'Ravi', 'phone' => '+91 98765 11111', 'role' => 'staff', 'password' => 'chalk-and-cue'])
        ->call('create')
        ->assertHasFormErrors(['phone']);
});

it('switches a login off', function () {
    owner();
    $staff = User::factory()->staff(Club::current())->create();

    Livewire::test(EditStaff::class, ['record' => $staff->getRouteKey()])
        ->fillForm(['active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    nextRequest();
    $this->actingAs($staff->fresh())->get('/counter')->assertRedirect('/login');
});

it('won’t let the owner switch off or demote their own login', function () {
    $me = owner();

    Livewire::test(EditStaff::class, ['record' => $me->getRouteKey()])
        ->fillForm(['active' => false])
        ->call('save')
        ->assertHasFormErrors(['active']);

    Livewire::test(EditStaff::class, ['record' => $me->getRouteKey()])
        ->fillForm(['role' => 'staff'])
        ->call('save')
        ->assertHasFormErrors(['role']);

    expect($me->fresh()->active)->toBeTrue()
        ->and($me->fresh()->roleIn(Club::current())?->value)->toBe('owner');
});

it('makes a staff login an owner', function () {
    owner();
    $staff = User::factory()->staff(Club::current())->create();

    Livewire::test(EditStaff::class, ['record' => $staff->getRouteKey()])
        ->fillForm(['role' => 'owner'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($staff->fresh()->roleIn(Club::current())?->value)->toBe('owner')
        ->and(Activity::where('action', 'user.changed')->latest('created_at')->first()->data['fields'])->toContain('role');
});

it('resets a password', function () {
    owner();
    $staff = User::factory()->staff(Club::current())->create();

    Livewire::test(ListStaff::class)
        ->callAction(TestAction::make('resetPassword')->table($staff), ['password' => 'new-chalk-99'])
        ->assertHasNoFormErrors();

    expect(Hash::check('new-chalk-99', $staff->fresh()->password))->toBeTrue()
        ->and(Activity::where('action', 'user.password_reset')->exists())->toBeTrue();
});

it('signs a login out everywhere', function () {
    $staff = User::factory()->staff(readyClub())->create(['phone' => '+919876511111']);
    $this->post('/login', ['login' => '98765 11111', 'password' => 'password']);
    nextRequest();
    $this->get('/counter')->assertOk();

    $this->travel(1)->minutes();
    app(SignOutEverywhere::class)->handle($staff, User::factory()->owner(Club::current())->create());

    nextRequest();
    $this->get('/counter')->assertRedirect('/login');
    $this->assertGuest();
    expect(Activity::where('action', 'user.signed_out_everywhere')->where('subject_id', $staff->id)->exists())->toBeTrue();
});

it('ends "keep me signed in" too', function () {
    $staff = User::factory()->staff(readyClub())->create(['phone' => '+919876511111']);
    $remember = $this->post('/login', ['login' => '98765 11111', 'password' => 'password', 'remember' => 'on'])
        ->getCookie(Auth::guard()->getRecallerName());

    // the cookie alone gets back in…
    nextRequest();
    $this->flushSession();
    $this->withCookie($remember->getName(), $remember->getValue())->get('/counter')->assertOk();

    // …until the owner signs the login out everywhere
    $this->travel(1)->minutes();
    app(SignOutEverywhere::class)->handle($staff, User::factory()->owner(Club::current())->create());
    nextRequest();
    $this->flushSession();
    $this->withCookie($remember->getName(), $remember->getValue())->get('/counter')->assertRedirect('/login');
});

it('lets the login back in after signing in again', function () {
    $staff = User::factory()->staff(readyClub())->create(['phone' => '+919876511111']);
    app(SignOutEverywhere::class)->handle($staff, User::factory()->owner(Club::current())->create());

    $this->travel(1)->minutes();
    $this->post('/login', ['login' => '98765 11111', 'password' => 'password'])->assertRedirect('/counter');
    nextRequest();
    $this->get('/counter')->assertOk();
});

it('signs the login out on the club PC too', function () {
    useHubDatabase();
    $staff = pairedPc(new InProcessTransport);
    onHub(fn () => $this->post('/login', ['login' => '91234 56789', 'password' => 'password', 'remember' => 'on'])->assertRedirect('/counter'));
    $tokenBefore = onHub(fn () => DB::table('users')->where('id', $staff->id)->value('remember_token'));

    $this->travel(1)->minutes();
    onCloud(fn () => app(SignOutEverywhere::class)->handle(User::find($staff->id), User::factory()->owner(Club::current())->create()));
    syncPc();

    expect(onHub(fn () => DB::table('users')->where('id', $staff->id)->value('remember_token')))->not->toBe($tokenBefore);
    nextRequest();
    onHub(fn () => $this->get('/counter')->assertRedirect('/login'));
});

it('gets a new login to the club PC on the next sync', function () {
    useHubDatabase();
    pairedPc(new InProcessTransport);

    onCloud(function () {
        owner();
        Livewire::test(CreateStaff::class)
            ->fillForm(['name' => 'Ravi', 'phone' => '98765 11111', 'role' => 'staff', 'password' => 'chalk-and-cue'])
            ->call('create')
            ->assertHasNoFormErrors();
    });
    syncPc();

    Auth::logout();
    nextRequest();
    $this->flushSession();
    onHub(fn () => $this->post('/login', ['login' => '98765 11111', 'password' => 'chalk-and-cue'])->assertRedirect('/counter'));
});

it('shows when a login was last active', function () {
    owner();
    $staff = User::factory()->staff(Club::current())->create(['name' => 'Ravi']);
    Activity::create(['club_id' => Club::current()->id, 'user_id' => $staff->id, 'action' => 'session.started', 'subject_type' => 'station', 'subject_id' => '1', 'created_at' => ist('2026-12-10 19:42')]);
    $this->travel(5)->hours();

    Livewire::test(ListStaff::class)->assertSee('10 Dec, 7:42 PM');
});

it('keeps a login that has worked at the counter', function () {
    owner();
    $used = User::factory()->staff(Club::current())->create();
    $unused = User::factory()->staff(Club::current())->create();
    Activity::create(['club_id' => Club::current()->id, 'user_id' => $used->id, 'action' => 'session.started', 'subject_type' => 'station', 'subject_id' => '1', 'created_at' => now()]);

    Livewire::test(ListStaff::class)
        ->assertActionHidden(TestAction::make('delete')->table($used))
        ->assertActionVisible(TestAction::make('delete')->table($unused));
});

it('lists only this club’s logins', function () {
    owner();
    $here = User::factory()->staff(Club::current())->create(['name' => 'Ravi Here']);
    $other = Club::factory()->create();
    $elsewhere = User::factory()->staff($other)->create(['name' => 'Meena Elsewhere']);

    Livewire::test(ListStaff::class)
        ->assertCanSeeTableRecords([$here])
        ->assertCanNotSeeTableRecords([$elsewhere]);
});

it('refuses staff', function () {
    $this->actingAs(User::factory()->staff(launchClub())->create());

    Livewire::test(CreateStaff::class)->assertForbidden();
});
