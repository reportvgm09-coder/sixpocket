<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->club = currentClub();
    Notification::fake();
});

/**
 * The confirmation text a page shows after the last form was sent.
 */
function statusOn(string $page): string
{
    $html = test()->get($page)->getContent();

    return preg_match('/<p[^>]*id="status"[^>]*>(.*?)<\/p>/s', $html, $m)
        ? trim(html_entity_decode(strip_tags($m[1])))
        : '';
}

it('links to the reset page from the login page', function () {
    $this->get('/login')->assertSee('/forgot-password');
});

it('shows the forgot-password form', function () {
    $this->get('/forgot-password')->assertOk()->assertSee('Email');
});

it('emails a reset link to the person with that email', function () {
    $owner = User::factory()->owner($this->club)->create(['email' => 'owner@sixpocket.in']);

    $this->post('/forgot-password', ['email' => ' Owner@SixPocket.in ']);

    Notification::assertSentTo($owner, ResetPassword::class);
});

it('gives the same reply for an unknown email and sends nothing', function () {
    User::factory()->owner($this->club)->create(['email' => 'owner@sixpocket.in']);

    $this->post('/forgot-password', ['email' => 'owner@sixpocket.in']);
    $known = statusOn('/forgot-password');

    $this->post('/forgot-password', ['email' => 'nobody@sixpocket.in']);
    $unknown = statusOn('/forgot-password');

    expect($known)->not->toBe('')->toBe($unknown);
    Notification::assertSentTimes(ResetPassword::class, 1);
});

it('lets them choose a new password with the emailed link, then sign in with it', function () {
    $owner = User::factory()->owner($this->club)->create([
        'email' => 'owner@sixpocket.in',
        'password' => 'old-password',
    ]);
    $this->post('/forgot-password', ['email' => 'owner@sixpocket.in']);

    $token = null;
    Notification::assertSentTo($owner, ResetPassword::class, function (ResetPassword $mail) use (&$token) {
        $token = $mail->token;

        return true;
    });

    $this->get("/reset-password/{$token}?email=owner@sixpocket.in")->assertOk();

    $this->post('/reset-password', [
        'token' => $token,
        'email' => 'owner@sixpocket.in',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertRedirect('/login');

    expect(statusOn('/login'))->not->toBe('');

    $this->post('/login', ['login' => 'owner@sixpocket.in', 'password' => 'new-password-123'])
        ->assertRedirect('/admin');
    $this->assertAuthenticatedAs($owner);
});

it('does not change the password when the link is wrong', function () {
    $owner = User::factory()->owner($this->club)->create([
        'email' => 'owner@sixpocket.in',
        'password' => 'old-password',
    ]);

    $this->post('/reset-password', [
        'token' => 'not-a-real-token',
        'email' => 'owner@sixpocket.in',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('old-password', $owner->fresh()->password))->toBeTrue();
});

it('asks for a new password of at least 8 characters, typed the same twice', function (string $password, string $again) {
    $this->post('/reset-password', [
        'token' => 'any',
        'email' => 'owner@sixpocket.in',
        'password' => $password,
        'password_confirmation' => $again,
    ])->assertSessionHasErrors('password');
})->with([
    'too short' => ['short', 'short'],
    'typed differently' => ['new-password-123', 'new-password-124'],
]);
