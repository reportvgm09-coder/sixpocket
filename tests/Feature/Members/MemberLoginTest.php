<?php

use App\Counter\CounterException;
use App\Credit\Customers;
use App\Credit\RemoveCustomerDetails;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Members\EndMembership;
use App\Members\MakeMember;
use App\Members\NewLoginCode;
use App\Members\SignInMember;
use App\Models\MemberLogin;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

const MEMBER_PHONE = '9876543210';
const STRANGER_PHONE = '9800000009';

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->boss = User::factory()->owner($this->club)->create();
    $this->ravi = app(Customers::class)->forPhone(MEMBER_PHONE, 'Ravi');
    $this->membership = app(MakeMember::class)->handle($this->club, $this->ravi, $this->boss);
    $this->code = $this->membership->newCode;
});

function signInWith(string $code, string $phone = MEMBER_PHONE): TestResponse
{
    return test()->post('/member/login', ['phone' => $phone, 'code' => $code]);
}

/** Signs in and returns what the phone keeps. */
function memberCookie(): string
{
    return signInWith(test()->code)->assertSessionHasNoErrors()->getCookie('member')->getValue();
}

function signedIn(string $cookie): bool
{
    return str_contains(test()->withCookie('member', $cookie)->get('/')->assertOk()->getContent(), 'Sign out');
}

function wrongCode(): string
{
    return test()->code === '000000' ? '000001' : '000000';
}

it('signs a member in with their number and code, again and again', function () {
    $this->get('/member/login')->assertOk()->assertSee('Member code')->assertDontSee('SMS');
    expect($this->code)->toMatch('/^\d{6}$/');

    $response = signInWith(substr($this->code, 0, 3).' '.substr($this->code, 3), '098765 43210')->assertRedirect('/account');
    $cookie = $response->getCookie('member');
    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getExpiresTime())->toBe(now()->addDays(90)->getTimestamp())
        ->and(signedIn($cookie->getValue()))->toBeTrue()
        ->and(MemberLogin::sole()->token_hash)->toBe(hash('sha256', $cookie->getValue()));

    $this->travel(91)->days();
    expect(signedIn($cookie->getValue()))->toBeFalse()->and(signedIn(memberCookie()))->toBeTrue();
});

it('keeps the code only scrambled', function () {
    $row = json_encode($this->membership->fresh()->getAttributes());
    expect($row)->toContain('code_hash')->not->toContain($this->code)
        ->and($this->membership->fresh()->newCode)->toBeNull()
        ->and($this->membership->toArray())->not->toHaveKey('code_hash');
});

it('answers a stranger exactly as a member with a wrong code', function () {
    signInWith(wrongCode())->assertRedirect('/member/login')->assertSessionHasErrors(['code' => SignInMember::WRONG]);
    signInWith('000000', STRANGER_PHONE)->assertRedirect('/member/login')->assertSessionHasErrors(['code' => SignInMember::WRONG]);
    signInWith('')->assertSessionHasErrors(['code' => SignInMember::WRONG]);
    signInWith($this->code, '12345')->assertSessionHasErrors('phone');
    $this->post('/member/login', ['phone' => ['x'], 'code' => ['x']])->assertSessionHasErrors('phone');
    expect(MemberLogin::count())->toBe(0)->and(session()->getOldInput())->not->toHaveKey('code');
});

it('allows five wrong tries on a number, then makes them wait', function () {
    foreach (range(1, 4) as $try) {
        signInWith(wrongCode());
    }
    signInWith($this->code)->assertSessionHasNoErrors(); // which clears the count

    foreach (range(1, 5) as $try) {
        signInWith(wrongCode())->assertSessionHasErrors(['code' => SignInMember::WRONG]);
    }
    signInWith($this->code)->assertSessionHasErrors(['code' => SignInMember::TOO_MANY]);

    $this->travel(16)->minutes();
    signInWith($this->code)->assertSessionHasNoErrors();
});

it('allows 20 wrong tries from one connection, and right ones don’t count', function () {
    foreach (range(1, 5) as $n) {
        signInWith($this->code)->assertSessionHasNoErrors();
    }
    foreach (range(1, 20) as $n) {
        signInWith('000000', '98000001'.sprintf('%02d', $n))->assertSessionHasErrors(['code' => SignInMember::WRONG]);
    }
    signInWith($this->code)->assertSessionHasErrors(['code' => SignInMember::TOO_MANY]);
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9']);
    signInWith($this->code)->assertSessionHasNoErrors();
});

it('lets staff give a new code, which ends the old one everywhere', function () {
    $cookie = memberCookie();
    $staff = User::factory()->staff($this->club)->create();
    expect(fn () => app(NewLoginCode::class)->handle($this->club, $this->ravi, User::factory()->create()))->toThrow(CounterException::class, 'Only the club');

    foreach (range(1, 6) as $try) {
        signInWith(wrongCode());
    }
    do {
        $new = app(NewLoginCode::class)->handle($this->club, $this->ravi, $staff);
    } while ($new === $this->code);

    expect(signedIn($cookie))->toBeFalse();
    signInWith($new)->assertSessionHasNoErrors(); // no waiting after the wrong tries
    signInWith($this->code)->assertSessionHasErrors('code');
});

it('gives a code to a member from before there were codes', function () {
    $this->membership->update(['code_hash' => null]);
    signInWith($this->code)->assertSessionHasErrors(['code' => SignInMember::WRONG]);

    $this->actingAs($this->boss);
    Livewire::test(ViewCustomer::class, ['record' => $this->ravi->id])->assertSee('No login code yet')
        ->callAction('newLoginCode')->assertNotified('New code made')->assertDontSee('No login code yet');
    expect(Membership::sole()->code_hash)->not->toBeNull();
});

it('refuses the code once the membership ended', function () {
    app(EndMembership::class)->handle($this->club, $this->ravi, $this->boss);
    signInWith($this->code)->assertSessionHasErrors(['code' => SignInMember::WRONG]);
});

it('signs a member out everywhere when it ends, for good', function () {
    $cookie = memberCookie();
    app(EndMembership::class)->handle($this->club, $this->ravi, $this->boss);
    expect(signedIn($cookie))->toBeFalse();

    app(MakeMember::class)->handle($this->club, $this->ravi, $this->boss);
    expect(signedIn($cookie))->toBeFalse();
});

it('signs them out when their number changes', function () {
    $cookie = memberCookie();
    $this->ravi->update(['phone' => '+919811111111']);
    expect(signedIn($cookie))->toBeFalse();
});

it('signs them out when their details are deleted', function () {
    $cookie = memberCookie();
    app(RemoveCustomerDetails::class)->handle($this->ravi, $this->boss);
    expect(signedIn($cookie))->toBeFalse()->and(MemberLogin::count())->toBe(0);
});

it('signs out, and a copied cookie stops working', function () {
    $cookie = memberCookie();
    $this->withCookie('member', $cookie)->post('/member/logout')->assertRedirect('/')->assertCookieExpired('member');
    expect(signedIn($cookie))->toBeFalse()->and(signedIn('made-up'))->toBeFalse();
});

it('never opens the staff pages', function () {
    $cookie = memberCookie();
    $this->withCookie('member', $cookie)->get('/counter')->assertRedirect('/login');
    $this->withCookie('member', $cookie)->get('/admin')->assertRedirect();
    $this->assertGuest();
});

it('opens the website on the tables, with sign-in in the menu', function () {
    $this->get('/')->assertOk()->assertSee('See what', false)->assertDontSee('noindex')
        ->assertSee('Member login')->assertSee('href="'.route('member.login').'"', false);
    $this->get('/member/login')->assertOk()->assertSee('Member code')->assertSee('Book as guest')
        ->assertSee('href="'.route('home').'"', false)->assertSee('noindex');
});

it('takes links to /book to the tables', function () {
    $this->get('/book')->assertRedirect('/');
    $this->get('/book?book=pool-1')->assertRedirect('/?book=pool-1');
    $this->withCookie('member', memberCookie())->get('/')->assertOk()->assertSee('Sign out');
});
