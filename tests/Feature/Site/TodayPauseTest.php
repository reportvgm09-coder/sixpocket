<?php

use App\Hub\IssuePairingCode;
use App\Hub\PairHub;
use App\Hub\TodayPause;
use App\Livewire\Counter;
use App\Models\Club;
use App\Models\Hub;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;

const PAUSED = "We can't take online bookings for today right now. Call or WhatsApp the club.";

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 19:00'));
    $this->club = readyClub();
});

/**
 * Pairs a PC with the club, last caught up the given number of seconds ago.
 */
function pcCaughtUp(?int $secondsAgo): string
{
    $club = test()->club;
    $token = app(PairHub::class)->handle(app(IssuePairingCode::class)->handle($club, now()), 'Counter PC', '1.0.0', now())['token'];
    caughtUp($secondsAgo);

    return $token;
}

function caughtUp(?int $secondsAgo): void
{
    Hub::where('club_id', test()->club->id)->whereNull('revoked_at')
        ->update(['caught_up_at' => $secondsAgo === null ? null : now()->subSeconds($secondsAgo)]);
}

function todayPauseBooking(string $date, string $at): array
{
    return [
        'game' => 'pool', 'station' => 'any', 'date' => $date, 'at' => $at, 'minutes' => 60,
        'name' => 'Ravi', 'phone' => '98765 43210', 'request_token' => (string) Str::uuid(),
    ];
}

it('pauses today only while the club is open and the PC has not caught up for a minute', function () {
    $club = fn () => Club::find($this->club->id);

    expect(TodayPause::active($club(), now()))->toBeFalse(); // no PC

    pcCaughtUp(61);
    expect(TodayPause::active($club(), now()))->toBeTrue();

    caughtUp(59);
    expect(TodayPause::active($club(), now()))->toBeFalse();

    caughtUp(null);
    expect(TodayPause::active($club(), now()))->toBeTrue();

    // Before opening nobody can be playing, so nothing can clash.
    Carbon::setTestNow(ist('2026-12-10 10:00'));
    caughtUp(3600);
    expect(TodayPause::active($club(), now()))->toBeFalse();

    Carbon::setTestNow(ist('2026-12-10 19:00'));
    Hub::query()->update(['revoked_at' => now()]);
    expect(TodayPause::active($club(), now()))->toBeFalse();
});

it('offers no times today while paused, and normal times tomorrow', function () {
    pcCaughtUp(120);

    $this->getJson('/api/availability?game=pool&date=2026-12-10')->assertOk()
        ->assertJson(['date' => '2026-12-10', 'times' => [], 'paused' => true, 'message' => PAUSED])
        ->assertJsonStructure(['durations']);

    $tomorrow = $this->getJson('/api/availability?game=pool&date=2026-12-11')->assertOk();
    expect($tomorrow->json('paused'))->toBeFalse()
        ->and($tomorrow->json('times'))->not->toBeEmpty();
});

it('refuses an online booking for today while paused but takes a phone booking from the PC', function () {
    $token = pcCaughtUp(120);

    $this->postJson('/api/bookings', todayPauseBooking('2026-12-10', '2026-12-10 21:00'))
        ->assertStatus(422)
        ->assertJson(['error' => 'paused', 'message' => PAUSED, 'field' => 'date']);

    $this->postJson('/api/bookings', todayPauseBooking('2026-12-11', '2026-12-11 18:00'))->assertCreated();

    $staff = User::factory()->staff($this->club)->create();
    $this->withToken($token)->postJson('/api/hub/bookings', [
        'id' => strtolower((string) Str::ulid()), 'code' => 'SP-2345', 'access_token' => Str::random(40),
        'request_token' => 'pc-1', 'game' => 'pool', 'station' => null, 'mode' => null,
        'date' => '2026-12-10', 'at' => '2026-12-10 21:00', 'minutes' => 60,
        'name' => 'Ravi', 'phone' => '98765 43210', 'user_id' => $staff->id,
    ])->assertCreated();
});

it('asks customers to call to cancel a booking for today while paused', function () {
    $today = bookingAt(station('Pool 1'), '2026-12-10 21:00');
    $tomorrow = bookingAt(station('Pool 2'), '2026-12-11 18:00', phone: '+919800000002');
    pcCaughtUp(120);

    $this->get($today->url())->assertOk()
        ->assertSee("Call the club to cancel today's booking.")
        ->assertDontSee('Cancel booking');

    $this->post("/b/{$today->code}/cancel", ['k' => $today->access_token])
        ->assertRedirect($today->url())
        ->assertSessionHas('error', "Call the club to cancel today's booking.");
    expect($today->fresh()->status)->toBe('booked');

    $this->get($tomorrow->url())->assertSee('Cancel booking');
    $this->post("/b/{$tomorrow->code}/cancel", ['k' => $tomorrow->access_token])
        ->assertSessionHas('status', 'Booking cancelled.');
});

it('pauses the live map', function () {
    station('PS5 2')->update(['active' => false]);
    pcCaughtUp(120);

    $live = $this->getJson('/api/live')->assertOk();

    expect($live->json('paused'))->toBeTrue()
        ->and(collect($live->json('stations'))->where('id', station('Snooker 1')->id)->first())
        ->toMatchArray(['state' => 'unknown', 'note' => 'Call to check'])
        ->and(collect($live->json('stations'))->where('id', station('PS5 2')->id)->first()['state'])->toBe('off');

    Carbon::setTestNow(now()->addSeconds(5)); // the live answer is worked out every 5 seconds
    caughtUp(5);
    expect($this->getJson('/api/live')->json('paused'))->toBeFalse();
});

it('marks Today as call to book on the homepage while paused', function () {
    pcCaughtUp(120);

    $html = $this->get('/')->assertOk()->getContent();
    preg_match('#<script type="application/json" id="sp-data">(.+?)</script>#s', $html, $m);
    $data = json_decode($m[1], true);

    expect($data['dates'][0])->toMatchArray(['date' => '2026-12-10', 'top' => 'Today', 'paused' => true])
        ->and($data['dates'][1]['paused'])->toBeFalse()
        ->and($data['live']['paused'])->toBeTrue();
});

it('sends the website counter to the club PC for a club with a PC', function () {
    $staff = User::factory()->staff($this->club)->create();
    pcCaughtUp(5);

    $this->actingAs($staff)->get('/counter')->assertOk()
        ->assertSee('The counter for The Six Pocket runs on the club PC.')
        ->assertDontSee('Open bills');

    // A counter left open from before the pairing can't change anything.
    Livewire::actingAs($staff)->test(Counter::class)
        ->call('openStart', station('Pool 1')->id)
        ->call('start')
        ->assertDispatched('toast', kind: 'error', text: 'The counter for The Six Pocket runs on the club PC.');
    expect(PlaySession::count())->toBe(0);
});
