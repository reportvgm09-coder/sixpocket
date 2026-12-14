<?php

use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->club = currentClub();
});

function staffWithPhone(Club $club, array $attributes = []): User
{
    return User::factory()->staff($club)->create([
        'phone' => '+919876543210',
        'password' => 'right-password',
        ...$attributes,
    ]);
}

/**
 * The error the login page shows after the last attempt.
 */
function lastLoginError(): string
{
    $html = test()->get('/login')->getContent();

    return preg_match('/<p[^>]*id="login-error"[^>]*>(.*?)<\/p>/s', $html, $m)
        ? trim(html_entity_decode(strip_tags($m[1])))
        : '';
}

it('shows the login form', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Mobile number or email')
        ->assertSee('Password');
});

it('asks for both fields when the form is sent empty', function () {
    $this->post('/login', [])->assertSessionHasErrors(['login', 'password']);
    $this->assertGuest();
});

it('lets the owner sign in with their email and takes them to the owner pages', function () {
    $owner = User::factory()->owner($this->club)->create([
        'email' => 'owner@sixpocket.in',
        'password' => 'right-password',
    ]);

    $this->post('/login', ['login' => 'owner@sixpocket.in', 'password' => 'right-password'])
        ->assertRedirect('/admin');

    $this->assertAuthenticatedAs($owner);
});

it('accepts an email typed with capital letters', function () {
    $owner = User::factory()->owner($this->club)->create([
        'email' => 'owner@sixpocket.in',
        'password' => 'right-password',
    ]);

    $this->post('/login', ['login' => ' Owner@SixPocket.in ', 'password' => 'right-password']);

    $this->assertAuthenticatedAs($owner);
});

it('lets staff sign in with their mobile number however they type it', function (string $typed) {
    $staff = staffWithPhone($this->club);

    $this->post('/login', ['login' => $typed, 'password' => 'right-password'])
        ->assertRedirect('/counter');

    $this->assertAuthenticatedAs($staff);
})->with(['9876543210', '+91 98765 43210', '098765-43210']);

it('gives the same answer for a wrong password and an unknown number', function () {
    staffWithPhone($this->club);

    $this->post('/login', ['login' => '9876543210', 'password' => 'wrong-password']);
    $wrongPassword = lastLoginError();

    $this->post('/login', ['login' => '9123456789', 'password' => 'wrong-password']);
    $unknownNumber = lastLoginError();

    expect($wrongPassword)->not->toBe('')->toBe($unknownNumber);
    $this->assertGuest();
});

it('does not let a switched-off login in, and says to ask the owner', function () {
    staffWithPhone($this->club, ['active' => false]);

    $this->post('/login', ['login' => '9876543210', 'password' => 'right-password']);

    expect(lastLoginError())->toContain('owner');
    $this->assertGuest();
});

it('does not let in someone who has no role at this club', function () {
    staffWithPhone(Club::factory()->create());

    $this->post('/login', ['login' => '9876543210', 'password' => 'right-password'])
        ->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('locks a number for a while after five wrong passwords', function () {
    staffWithPhone($this->club);

    foreach (range(1, 5) as $try) {
        $this->post('/login', ['login' => '9876543210', 'password' => 'wrong-password']);
    }
    $this->post('/login', ['login' => '9876543210', 'password' => 'right-password']);

    expect(lastLoginError())->toContain('Too many');
    $this->assertGuest();
});

it('counts wrong passwords against the number, however it is typed', function () {
    staffWithPhone($this->club);

    foreach (['9876543210', '+91 98765 43210', '098765-43210', '919876543210', '98765 43210'] as $typed) {
        $this->post('/login', ['login' => $typed, 'password' => 'wrong-password']);
    }
    $this->post('/login', ['login' => '9876543210', 'password' => 'right-password']);

    $this->assertGuest();
});

it('opens the login again once the lock has passed', function () {
    $staff = staffWithPhone($this->club);

    foreach (range(1, 5) as $try) {
        $this->post('/login', ['login' => '9876543210', 'password' => 'wrong-password']);
    }
    $this->travel(61)->seconds();

    $this->post('/login', ['login' => '9876543210', 'password' => 'right-password'])
        ->assertRedirect('/counter');
    $this->assertAuthenticatedAs($staff);
});

it('keeps the device signed in when "keep me signed in" is ticked', function () {
    staffWithPhone($this->club);

    $this->post('/login', ['login' => '9876543210', 'password' => 'right-password', 'remember' => 'on'])
        ->assertCookie(Auth::guard()->getRecallerName());
});

it('does not keep the device signed in when the box is unticked', function () {
    staffWithPhone($this->club);

    $this->post('/login', ['login' => '9876543210', 'password' => 'right-password'])
        ->assertCookieMissing(Auth::guard()->getRecallerName());
});

it('sends a signed-out visitor to the login page, then back where they were going', function () {
    User::factory()->owner($this->club)->create(['email' => 'owner@sixpocket.in', 'password' => 'right-password']);

    $this->get('/counter')->assertRedirect('/login');

    $this->post('/login', ['login' => 'owner@sixpocket.in', 'password' => 'right-password'])
        ->assertRedirect('/counter');
});

it('sends someone already signed in away from the login page', function () {
    $this->actingAs(staffWithPhone($this->club))
        ->get('/login')
        ->assertRedirect('/counter');
});

it('keeps staff out of the owner pages', function () {
    $this->actingAs(staffWithPhone($this->club))
        ->get('/admin')
        ->assertForbidden();
});

it('lets the owner open the counter screen', function () {
    $this->actingAs(User::factory()->owner($this->club)->create())
        ->get('/counter')
        ->assertOk();
});

it('signs a user out', function () {
    $this->actingAs(staffWithPhone($this->club))
        ->post('/logout')
        ->assertRedirect('/login');

    $this->assertGuest();
});

it('signs out a user whose login is switched off while they are signed in', function () {
    $staff = staffWithPhone($this->club);
    $this->actingAs($staff)->get('/counter')->assertOk();

    $staff->update(['active' => false]);

    $this->get('/counter')->assertRedirect('/login');
    $this->assertGuest();
});
