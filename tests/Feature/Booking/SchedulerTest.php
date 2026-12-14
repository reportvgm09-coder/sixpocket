<?php

use App\Booking\MarkNoShows;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Customer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
});

it('marks a booking as a no-show at its start plus the grace period, not before', function () {
    $booking = bookingAt(station('Snooker 2'), '2026-12-10 20:30');

    expect(MarkNoShows::run($this->club, ist('2026-12-10 20:44')))->toBe(0)
        ->and($booking->fresh()->status)->toBe(Booking::BOOKED);

    expect(MarkNoShows::run($this->club, ist('2026-12-10 20:45')))->toBe(1)
        ->and($booking->fresh()->status)->toBe(Booking::NO_SHOW)
        ->and(Activity::where('action', 'booking.no_show')->where('subject_id', $booking->id)->exists())->toBeTrue();
});

it('leaves checked-in, cancelled and later bookings alone', function () {
    $in = bookingAt(station('Snooker 1'), '2026-12-10 18:00', status: Booking::CHECKED_IN);
    $off = bookingAt(station('Pool 1'), '2026-12-10 18:00', status: Booking::CANCELLED);
    $later = bookingAt(station('Pool 2'), '2026-12-10 22:00');

    expect(MarkNoShows::run($this->club, ist('2026-12-10 21:00')))->toBe(0)
        ->and($in->fresh()->status)->toBe(Booking::CHECKED_IN)
        ->and($off->fresh()->status)->toBe(Booking::CANCELLED)
        ->and($later->fresh()->status)->toBe(Booking::BOOKED);
});

it('marks no-shows from the command', function () {
    bookingAt(station('Snooker 2'), '2026-12-10 20:30');
    Carbon::setTestNow(ist('2026-12-10 21:00'));

    $this->artisan('bookings:mark-no-shows')->assertSuccessful();

    expect(Booking::where('status', Booking::NO_SHOW)->count())->toBe(1);
});

it('removes a customer\'s name and number 12 months after their last booking', function () {
    bookingAt(station('Snooker 2'), '2025-12-01 20:00', phone: '+919800000001');
    bookingAt(station('Pool 1'), '2026-11-20 20:00', phone: '+919800000002');
    $old = Customer::where('phone', '+919800000001')->first();
    $recent = Customer::where('phone', '+919800000002')->first();
    Carbon::setTestNow(ist('2026-12-10 21:00'));

    $this->artisan('customers:prune')->assertSuccessful();

    expect($old->fresh())->name->toBe('Removed')->phone->toBeNull()
        ->and($old->bookings()->count())->toBe(1)
        ->and($recent->fresh())->name->toBe('Amit')->phone->toBe('+919800000002');
});

it('keeps a customer whose older booking is past 12 months but who booked again since', function () {
    bookingAt(station('Snooker 2'), '2025-10-01 20:00');
    bookingAt(station('Snooker 2'), '2026-06-01 20:00');
    Carbon::setTestNow(ist('2026-12-10 21:00'));

    $this->artisan('customers:prune')->assertSuccessful();

    expect(Customer::first()->phone)->toBe('+919800000001');
});

it('runs both jobs on a schedule', function () {
    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn ($event) => [preg_replace('/^.*artisan\S*\s+/', '', $event->command) => $event->expression]);

    expect($events->get('bookings:mark-no-shows'))->toBe('* * * * *')
        ->and($events->get('customers:prune'))->toBe('10 3 * * *');
});
