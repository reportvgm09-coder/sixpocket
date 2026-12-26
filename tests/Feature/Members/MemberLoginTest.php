<?php

use App\Credit\Customers;
use App\Credit\RemoveCustomerDetails;
use App\Members\EndMembership;
use App\Members\MakeMember;
use App\Models\LoginCode;
use App\Models\MemberLogin;
use App\Models\User;
use App\Sms\SmsFailed;
use App\Support\IndianMobile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const MEMBER_PHONE = '9876543210';
const STRANGER_PHONE = '9800000009';

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->boss = User::factory()->owner($this->club)->create();
    $this->ravi = app(Customers::class)->forPhone(MEMBER_PHONE, 'Ravi');
    app(MakeMember::class)->handle($this->club, $this->ravi, $this->boss);
    $this->wa = fakeWhatsApp();
    $this->wa->ready = false; // login has nothing to do with WhatsApp
    $this->sms = fakeSms();
});

function askCode(string $phone = MEMBER_PHONE): TestResponse
{
    return test()->post('/member/login', ['phone' => $phone]);
}

function enterCode(?string $code): TestResponse
{
    return test()->post('/member/code', ['code' => $code]);
}

/** Signs in and returns what the phone keeps. */
function memberCookie(): string
{
    askCode()->assertRedirect('/member/code');

    return enterCode(test()->sms->lastCode())->assertSessionHasNoErrors()->getCookie('member')->getValue();
}

function signedIn(string $cookie): bool
{
    return str_contains(test()->withCookie('member', $cookie)->get('/')->assertOk()->getContent(), 'Sign out');
}

function wrongCode(): string
{
    return test()->sms->lastCode() === '000000' ? '000001' : '000000';
}

it('signs a member in with the code from the SMS', function () {
    $this->get('/member/login')->assertOk()->assertSee('Send code')->assertSee('6-digit code by SMS')->assertDontSee('WhatsApp');
    askCode('098765 43210')->assertRedirect('/member/code');
    expect($this->wa->tries)->toBe(0);
    $this->get('/member/code')->assertOk()->assertSee('+91 98765 43210');

    expect($this->sms->sent)->toHaveCount(1)
        ->and($this->sms->sent[0]['phone'])->toBe('+91'.MEMBER_PHONE)
        ->and($code = $this->sms->lastCode())->toMatch('/^\d{6}$/');

    $response = enterCode(substr($code, 0, 3).' '.substr($code, 3))->assertRedirect();
    $cookie = $response->getCookie('member');
    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getExpiresTime())->toBe(now()->addDays(90)->getTimestamp())
        ->and(signedIn($cookie->getValue()))->toBeTrue()
        ->and(MemberLogin::sole()->token_hash)->toBe(hash('sha256', $cookie->getValue()));

    $this->travel(91)->days();
    expect(signedIn($cookie->getValue()))->toBeFalse();
});

it('answers a stranger exactly as a member, and sends them nothing', function () {
    $walk = function (string $phone) {
        $this->flushSession();
        $seen = [];
        $note = function (TestResponse $r) use (&$seen, $phone) {
            $body = str_replace([csrf_token(), '+91'.$phone, $phone, IndianMobile::display('+91'.$phone)], '*', (string) $r->getContent());
            $seen[] = [$r->getStatusCode(), $r->headers->get('Location'), array_keys($r->headers->all()), $body];
        };
        $note(askCode($phone));
        $note($this->get('/member/code'));
        foreach (range(1, 6) as $try) {
            $note(enterCode($phone === MEMBER_PHONE ? wrongCode() : '000000'));
            $note($this->get('/member/code'));
        }
        $note(askCode($phone)); // too soon
        $note($this->get('/member/code'));

        return $seen;
    };

    expect($walk(STRANGER_PHONE))->toBe($walk(MEMBER_PHONE))
        ->and(array_column($this->sms->sent, 'phone'))->toBe(['+91'.MEMBER_PHONE])
        ->and(LoginCode::where('phone', '+91'.STRANGER_PHONE)->sole()->code_hash)->toBeNull();
});

it('keeps the code only scrambled', function () {
    askCode();
    $row = (array) DB::table('login_codes')->first();
    expect($row['code_hash'])->toHaveLength(64)
        ->and(json_encode($row))->not->toContain($this->sms->lastCode())
        ->and($row['code_hash'])->not->toBe(hash('sha256', $this->sms->lastCode()));
});

it('refuses a code after 5 minutes, but not just before', function () {
    askCode();
    $this->travel(301)->seconds();
    enterCode($this->sms->lastCode())->assertSessionHasErrors('code');

    askCode();
    $this->travel(299)->seconds();
    enterCode($this->sms->lastCode())->assertSessionHasNoErrors();
});

it('refuses a code used once already', function () {
    askCode();
    $id = session('member_code');
    enterCode($this->sms->lastCode())->assertSessionHasNoErrors();

    $this->withSession(['member_code' => $id]);
    enterCode($this->sms->lastCode())->assertSessionHasErrors('code');
    expect(MemberLogin::count())->toBe(1);
});

it('allows five tries', function () {
    askCode();
    foreach (range(1, 4) as $try) {
        enterCode(wrongCode())->assertSessionHasErrors('code');
    }
    enterCode($this->sms->lastCode())->assertSessionHasNoErrors();

    $this->travel(31)->seconds();
    askCode();
    foreach (range(1, 5) as $try) {
        enterCode(wrongCode());
    }
    enterCode($this->sms->lastCode())->assertSessionHasErrors('code');
});

it('takes a code only in the browser that asked, and only the latest one', function () {
    askCode();
    $first = $this->sms->lastCode();
    $this->travel(31)->seconds();
    do {
        askCode();
    } while ($this->sms->lastCode() === $first && $this->travel(31)->seconds());
    enterCode($first)->assertSessionHasErrors('code');

    $this->flushSession();
    enterCode($this->sms->lastCode())->assertRedirect('/member/login');
    $this->get('/member/code')->assertRedirect('/member/login');
    expect(MemberLogin::count())->toBe(0);
});

it('makes them wait 30 seconds, and allows 3 codes an hour to a number', function () {
    askCode();
    $this->travel(29)->seconds();
    askCode()->assertSessionHasErrors(['phone' => 'Please wait 30 seconds before asking for another code.']);
    $this->travel(2)->seconds();
    askCode()->assertSessionHasNoErrors();
    $this->travel(31)->seconds();
    askCode()->assertSessionHasNoErrors();
    $this->travel(31)->seconds();
    askCode()->assertSessionHasErrors(['phone' => 'Too many tries. Please wait a while, or book with your number.']);
    expect($this->sms->sent)->toHaveCount(3);

    $this->travel(61)->minutes();
    askCode()->assertSessionHasNoErrors();
});

it('allows 10 an hour from one connection', function () {
    foreach (range(1, 10) as $n) {
        askCode('98000001'.sprintf('%02d', $n))->assertSessionHasNoErrors();
    }
    askCode()->assertSessionHasErrors('phone');
    $this->travel(31)->seconds();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9']);
    askCode()->assertSessionHasNoErrors();
});

it('sends at most 200 a day, and strangers do not use them up', function () {
    config(['sixpocket.members.codes_per_day' => 2]);
    askCode(STRANGER_PHONE);
    $this->travel(31)->seconds();
    askCode();
    $this->travel(31)->seconds();
    askCode()->assertSessionHasNoErrors();
    $this->travel(31)->seconds();
    askCode()->assertSessionHasErrors('phone');
    askCode(STRANGER_PHONE)->assertSessionHasErrors('phone');
    expect($this->sms->sent)->toHaveCount(2);

    $this->travel(1)->days();
    askCode()->assertSessionHasNoErrors();
});

it('says so when codes cannot be sent', function () {
    $down = 'We can’t send codes right now. You can still book with your number.';
    $this->sms->ready = false;
    $this->get('/member/login')->assertOk()->assertSee($down)->assertDontSee('Send code');
    askCode()->assertRedirect('/member/login');
    expect(LoginCode::count())->toBe(0);

    $this->sms->ready = true;
    $this->sms->fails = new SmsFailed('x');
    askCode()->assertRedirect('/member/code');
    $this->get('/member/login')->assertSee($down);
    $this->sms->fails = null;
    $this->travel(121)->seconds();
    $this->get('/member/login')->assertDontSee($down);

    // trouble with one number is not trouble for everyone
    $this->sms->fails = new SmsFailed('x', everyone: false);
    askCode();
    $this->get('/member/login')->assertDontSee($down);
});

it('asks for a proper number', function () {
    askCode('12345')->assertSessionHasErrors('phone');
    enterCode('123456')->assertRedirect('/member/login');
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
    expect(signedIn($cookie))->toBeFalse()->and(MemberLogin::count())->toBe(0)->and(LoginCode::count())->toBe(0);
});

it('refuses a code when the membership ended after it was sent', function () {
    askCode();
    app(EndMembership::class)->handle($this->club, $this->ravi, $this->boss);
    enterCode($this->sms->lastCode())->assertSessionHasErrors('code');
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
