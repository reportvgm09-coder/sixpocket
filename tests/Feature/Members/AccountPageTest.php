<?php

use App\Models\Bill;
use App\Models\Booking;
use App\Models\Club;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
});

function billFor(Customer $customer, string $number, string $status = 'paid', ?Club $club = null): Bill
{
    return tap(new Bill)->forceFill([
        'club_id' => ($club ?? Club::current())->id, 'customer_id' => $customer->id, 'status' => $status, 'opened_by' => User::factory()->create()->id,
        'invoice_number' => $number, 'paid_at' => now(), 'total_paise' => 36000, 'access_token' => str_pad(preg_replace('/\W/', '', $number), 40, 'x'),
    ])->saveQuietly() ? Bill::where('invoice_number', $number)->sole() : throw new RuntimeException;
}

it('needs signing in', function () {
    $this->get('/account')->assertRedirect('/member/login');
});

it('shows their own bookings and bills only', function () {
    $ravi = signInMember();
    $next = bookingAt(station('Snooker 1'), '2026-12-10 20:00', phone: $ravi->phone);
    $gone = bookingAt(station('Snooker 1'), '2026-12-10 21:00', status: 'cancelled', phone: $ravi->phone);
    $other = bookingAt(station('Pool 1'), '2026-12-10 20:00');
    $bill = billFor($ravi, 'TSP/26-27/1');
    billFor($ravi, 'TSP/26-27/2', 'cancelled');
    billFor($ravi, 'ELSE/1', club: Club::factory()->create());
    billFor($other->customer, 'TSP/26-27/3');

    $page = $this->get('/account')->assertOk()->assertSee('Ravi Kumar')
        ->assertSee($next->code)->assertSee($next->url())
        ->assertDontSee($gone->code)->assertDontSee($other->code)
        ->assertSee('TSP/26-27/1')->assertSee($bill->invoiceUrl())->assertSee('₹360')
        ->assertDontSee('TSP/26-27/2')->assertDontSee('ELSE/1')->assertDontSee('TSP/26-27/3')
        ->assertSee('You owe')->assertSee('₹0')->assertSee('Nothing to pay');
    expect($page->headers->get('Cache-Control'))->toContain('no-store');
});

it('says what is owed, either way', function () {
    $ravi = signInMember();
    $entry = fn (int $paise) => CreditEntry::create(['club_id' => $this->club->id, 'customer_id' => $ravi->id, 'type' => 'charge', 'amount_paise' => $paise, 'source' => 'counter']);
    $entry(45000);
    $this->get('/account')->assertSeeInOrder(['You owe', '₹450', 'Pay at the counter']);
    $entry(-50000);
    $this->get('/account')->assertSeeInOrder(['The club owes you', '₹50'])->assertDontSee('You owe');
});

it('cancels a booking, but not today while the club PC is out of touch', function () {
    $ravi = signInMember();
    $booking = bookingAt(station('Snooker 1'), '2026-12-10 20:00', phone: $ravi->phone);
    $cancel = fn () => $this->from('/account')->post('/b/'.$booking->code.'/cancel', ['k' => $booking->access_token, 'from' => 'account']);

    $hub = giveClubAPc();
    $hub->forceFill(['last_seen_at' => now()->subHour(), 'caught_up_at' => now()->subHour()])->save();
    $this->get('/account')->assertDontSee('Cancel booking');
    $cancel()->assertRedirect('/account')->assertSessionHas('error');
    expect($booking->fresh()->status)->toBe(Booking::BOOKED);

    $hub->forceFill(['last_seen_at' => now(), 'caught_up_at' => now()])->save();
    $this->get('/account')->assertSee('Cancel booking');
    $cancel()->assertRedirect('/account')->assertSessionHas('status', 'Booking cancelled.');
    expect($booking->fresh()->status)->toBe(Booking::CANCELLED);
});
