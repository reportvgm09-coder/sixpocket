<?php

use App\Members\EndMembership;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
});

function memberForm(array $with = []): array
{
    return $with + [
        'game' => 'snooker', 'station' => 'any', 'mode' => null, 'date' => '2026-12-10', 'at' => '2026-12-10 21:00',
        'minutes' => 60, 'website' => '', 'member' => true, 'request_token' => 'm-'.uniqid(),
    ];
}

it('books with nothing typed', function () {
    $ravi = signInMember();
    $this->postJson('/api/bookings', memberForm())->assertCreated();

    $booking = Booking::sole();
    expect($booking->customer_id)->toBe($ravi->id)->and($booking->guest_name)->toBeNull()
        ->and($booking->customerName())->toBe('Ravi Kumar');
});

it('ignores a number and name in the request', function () {
    $ravi = signInMember();
    $this->postJson('/api/bookings', memberForm(['phone' => '9800000002', 'name' => 'Someone']))->assertCreated();

    expect(Booking::sole()->customer_id)->toBe($ravi->id)->and(Booking::sole()->guest_name)->toBeNull()
        ->and(Customer::where('phone', '+919800000002')->exists())->toBeFalse();
});

it('has the same limits as a guest', function () {
    $ravi = signInMember();
    $this->postJson('/api/bookings', memberForm())->assertCreated();
    $this->postJson('/api/bookings', memberForm(['game' => 'pool']))->assertCreated();
    $this->postJson('/api/bookings', memberForm(['at' => '2026-12-10 18:00']))->assertStatus(422)->assertJson(['error' => 'limit']);

    Booking::query()->delete();
    $ravi->update(['blocked_at' => now()]);
    $this->postJson('/api/bookings', memberForm())->assertStatus(422)->assertJson(['error' => 'blocked']);
});

it('counts a member’s tries by their number, wherever they are', function () {
    signInMember();
    foreach (range(1, 6) as $n) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$n}"])->postJson('/api/bookings', memberForm(['at' => 'x']));
    }
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.7'])->postJson('/api/bookings', memberForm())->assertStatus(429);
});

it('says so when the sign-in has ended meanwhile', function () {
    $ravi = signInMember();
    app(EndMembership::class)->handle($this->club, $ravi, User::factory()->owner($this->club)->create());

    $this->postJson('/api/bookings', memberForm())->assertStatus(422)->assertJson(['error' => 'signed_out']);
    expect(Booking::count())->toBe(0);
    // and then books as a guest
    $this->postJson('/api/bookings', memberForm(['member' => false, 'phone' => '9876543210']))->assertCreated();
});

it('greets a member by first name and keeps the page out of caches', function () {
    $this->get('/book')->assertOk()->assertSee('"member":null', false)->assertSee('Member login');
    signInMember();
    $page = $this->get('/book')->assertOk()->assertSee('"member":"Ravi"', false)->assertSee('My account')->assertDontSee('9876543210');

    expect($page->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});
