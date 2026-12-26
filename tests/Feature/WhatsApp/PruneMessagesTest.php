<?php

use App\Models\LoginCode;
use App\Models\MemberLogin;
use App\Models\Message;
use App\WhatsApp\Template;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 12:00'));
    $this->club = readyClub();
});

it('clears codes after a day, sign-ins that ran out and messages after 90 days, and nothing newer', function () {
    $membership = signInMember()->memberships()->sole();
    MemberLogin::query()->delete();
    foreach (['old' => now(), 'new' => now()->addSecond()] as $token => $until) {
        MemberLogin::create(['membership_id' => $membership->id, 'phone' => '+919876543210', 'token_hash' => $token, 'last_seen_at' => now(), 'expires_at' => $until]);
    }
    LoginCode::query()->delete();
    LoginCode::create(['phone' => '1', 'sent_at' => now()->subDay()->subSecond()]);
    LoginCode::create(['phone' => '2', 'sent_at' => now()->subDay()->addSecond()]);
    foreach (['test' => now()->subDays(90)->subSecond(), 'booked' => now()->subDays(90)->addSecond()] as $kind => $at) {
        Message::forceCreate(['club_id' => $this->club->id, 'kind' => $kind, 'status' => 'sent', 'sent_at' => $at, 'created_at' => $at]);
    }

    $this->artisan('messages:prune')->assertSuccessful();

    expect(MemberLogin::pluck('token_hash')->all())->toBe(['new'])
        ->and(LoginCode::pluck('phone')->all())->toBe(['2'])
        ->and(Message::pluck('kind')->all())->toBe(['booked']);
});

it('runs every day', function () {
    expect(collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'messages:prune'))?->expression)->toBe('20 3 * * *');
});

it('ends a membership when the details go after 12 months', function () {
    $customer = signInMember();
    Carbon::setTestNow(ist('2027-12-11 12:00'));
    $this->artisan('customers:prune')->assertSuccessful();

    expect($customer->fresh())->phone->toBeNull()->whatsapp_user_id->toBeNull()
        ->and($customer->fresh()->isMember($this->club->id))->toBeFalse();
});

it('has every message text in the setup guide, with the values the site sends', function (Template $template) {
    $guide = file_get_contents(base_path('docs/whatsapp-setup.md'));
    preg_match("/^### `{$template->name}`\n(.*?)(?=^##)/ms", $guide, $found);
    expect($found)->not->toBeEmpty();
    $part = fn (string $label) => preg_match("/^\*\*{$label}[^*]*\*\*[^`]*```text\n(.*?)\n```/ms", $found[1], $m) ? $m[1] : null;
    $vars = fn (?string $text) => preg_match_all('/\{\{(\d+)\}\}/', (string) $text, $m) ? array_map('intval', $m[1]) : [];

    if ($template->name === 'login_code') {
        expect($found[1])->toContain('Authentication')->toContain('Copy code');

        return;
    }
    expect($vars($part('Body')))->toBe(range(1, count($template->body)))
        ->and($vars($part('Header')))->toBe([1])
        ->and($part('Body'))->not->toMatch('/^\{\{|\}\}$/')
        ->and($part('Button'))->toBe($template->button === null ? null : 'https://www.sixpocket.in/b/{{1}}')
        ->and($found[1])->toContain('Utility');
})->with([
    'code' => [fn () => Template::loginCode('123456')],
    'booked' => [fn () => Template::confirmed('Ravi', 'SP-1', 'T', 'W', '₹1', 15, 'l')],
    'reminder' => [fn () => Template::reminder('Ravi', '7 PM', 'T', 'W', 'l')],
    'changed' => [fn () => Template::changed('Ravi', 'SP-1', 'T', 'W', 'l')],
    'cancelled' => [fn () => Template::cancelled('Ravi', 'SP-1', 'T', 'W')],
]);
