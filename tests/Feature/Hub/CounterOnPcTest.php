<?php

use App\Counter\OpenCafeBill;
use App\Livewire\Counter;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 19:42:16'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
});

function pcCounter()
{
    return Livewire::actingAs(test()->staff)->test(Counter::class);
}

it('shows Online while in contact', function () {
    pcState(['lastContactAt' => now()->subSeconds(5)->toImmutable()]);

    pcCounter()->assertSeeHtml('<i aria-hidden="true"></i>Online')->assertDontSee('No internet since');
});

it('shows the offline banner after 15 seconds', function () {
    pcState(['lastContactAt' => ist('2026-12-10 19:42:00')]);

    pcCounter()
        ->assertSee("⚠ No internet since 7:42 PM. The counter works as normal. Online bookings made after 7:42 PM aren't shown, and the website has stopped taking bookings for today.")
        ->assertSeeHtml('<i aria-hidden="true"></i>Offline')
        ->assertDontSeeHtml('<i aria-hidden="true"></i>Online');
});

it('warns when the PC clock is off by more than 2 minutes', function () {
    pcState(['clockOffsetSeconds' => 420]);
    pcCounter()->assertSee("This PC's clock is 7 minutes slow. Bills use this clock. Fix the time in Windows settings.");

    pcState(['clockOffsetSeconds' => -190]);
    pcCounter()->assertSee("This PC's clock is 3 minutes fast. Bills use this clock. Fix the time in Windows settings.");

    pcState(['clockOffsetSeconds' => 100]);
    pcCounter()->assertDontSee("This PC's clock is");
});

it('says when sync has stopped', function () {
    pcState(['stopped' => 'That row belongs to another club.']);

    pcCounter()->assertSee('Sync stopped: That row belongs to another club. The counter still works. Call the developer.');
});

it('says when the app needs an update', function () {
    pcState(['updateNeeded' => true]);

    pcCounter()->assertSee('Update needed');
});

it('says Back online once, with the number of new online bookings', function () {
    pcState(['backOnlineAt' => now()->toImmutable(), 'backOnlineBookings' => 2]);

    pcCounter()
        ->assertDispatched('toast', kind: 'ok', text: 'Back online. 2 new online bookings.')
        ->call('$refresh')
        ->assertNotDispatched('toast');
});

it('words Back online for none and for one new booking', function () {
    pcState(['backOnlineAt' => now()->toImmutable(), 'backOnlineBookings' => 0]);
    pcCounter()->assertDispatched('toast', text: 'Back online.');

    pcState(['backOnlineAt' => now()->addSecond()->toImmutable(), 'backOnlineBookings' => 1]);
    pcCounter()->assertDispatched('toast', text: 'Back online. 1 new online booking.');

    // an old return isn't announced to a counter opened later
    pcState(['backOnlineAt' => now()->subMinutes(5)->toImmutable(), 'backOnlineBookings' => 3]);
    pcCounter()->assertNotDispatched('toast');
});

it("doesn't say Back online when the internet has dropped again", function () {
    // back at 7:41:46, then no contact since 7:41:56: offline once more
    pcState([
        'backOnlineAt' => now()->subSeconds(30)->toImmutable(),
        'lastContactAt' => now()->subSeconds(20)->toImmutable(),
        'backOnlineBookings' => 0,
    ]);

    pcCounter()
        ->assertSee('No internet since 7:41 PM')
        ->assertNotDispatched('toast');
});

it('shows nothing about the internet on the website counter', function () {
    pcCounter()->assertDontSee('Online')->assertDontSee('No internet');
});

it('has no public pages on the PC', function () {
    pcState();

    $this->get('/')->assertRedirect('/counter');
    $this->get('/menu')->assertNotFound();
    $this->get('/privacy')->assertNotFound();
    $this->get('/book')->assertNotFound();
    $this->get('/member/login')->assertNotFound();
    $this->get('/api/live')->assertNotFound();
    $this->get('/api/availability?game=snooker&date=2026-12-10')->assertNotFound();
    $this->postJson('/api/bookings', [])->assertNotFound();
    $this->get('/b/SP-2345')->assertNotFound();
});

it('points links shared from the PC at the website', function () {
    pcState();
    $bill = app(OpenCafeBill::class)->handle($this->club, $this->staff);
    $bill->forceFill(['invoice_number' => 'SP/2026-27/0001', 'total_paise' => 18000]); // as once paid
    $booking = bookingAt(station('Pool 1'), '2026-12-10 21:00');

    expect($bill->invoiceUrl())->toStartWith('https://www.sixpocket.in/i/')->toEndWith($bill->access_token)
        ->and($booking->url())->toStartWith('https://www.sixpocket.in/b/'.$booking->code.'?k=')
        ->and($bill->whatsappUrl())->toContain(rawurlencode('https://www.sixpocket.in/i/'));

    config(['sixpocket.mode' => 'cloud']);
    expect($bill->invoiceUrl())->toBe(url('/i/'.$bill->access_token));
});

it('shows the no-show count the website sent', function () {
    pcState();
    $due = bookingAt(station('Pool 1'), '2026-12-10 20:00', phone: '+919800000009');
    Customer::where('phone', '+919800000009')->update(['no_shows' => 2]);

    pcCounter()->assertSee('2 no-shows on this number');
});

it('counts no-shows itself on the website', function () {
    bookingAt(station('Pool 2'), '2026-12-01 19:00', status: 'no_show', phone: '+919800000009');
    bookingAt(station('Pool 2'), '2026-12-03 19:00', status: 'no_show', phone: '+919800000009');
    $due = bookingAt(station('Pool 1'), '2026-12-10 20:00', phone: '+919800000009');

    pcCounter()->assertSee('2 no-shows on this number')
        ->call('openBooking', $due->id)
        ->assertSee('This number has missed 2 bookings.');
});
