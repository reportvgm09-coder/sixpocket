<?php

use App\Counter\BookingCodeCheck;
use App\Counter\CounterException;
use App\Models\Booking;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 19:50'));
    readyClub();
    $this->pool = station('Pool 2');
    $this->booking = bookingAt($this->pool, '2026-12-10 20:00');
    $this->booking->update(['code' => 'SP-AB23']);
});

function typed(string $code): Booking
{
    return app(BookingCodeCheck::class)->find(test()->pool, $code, now());
}

it('takes the code however it is typed', function (string $code) {
    expect(typed($code)->is($this->booking))->toBeTrue();
})->with(['AB23', 'ab23', 'SP-AB23', 'sp ab23', ' spab23 ', 'a b 2 3']);

it('refuses a code nobody has', function (string $code) {
    expect(fn () => typed($code))->toThrow(CounterException::class, 'That code isn’t right.');
})->with(['ZZ99', '', 'AB2', 'AB234', '%']);

it('says where the code belongs when it is for another table', function () {
    bookingAt(station('Snooker 1'), '2026-12-10 21:00')->update(['code' => 'SP-CD45']);

    expect(fn () => typed('CD45'))->toThrow(CounterException::class, 'That code is for Snooker 1 at 9:00 PM.');
});

it('says the day when it is not today', function () {
    bookingAt($this->pool, '2026-12-11 21:00')->update(['code' => 'SP-CD45']);

    expect(fn () => typed('CD45'))->toThrow(CounterException::class, 'That code is for Pool 2 on Fri 11 Dec at 9:00 PM.');
});

it('says when the booking was cancelled or already used', function (string $status, string $why) {
    $this->booking->update(['status' => $status]);

    expect(fn () => typed('AB23'))->toThrow(CounterException::class, $why);
})->with([
    [Booking::CANCELLED, 'That booking was cancelled.'],
    [Booking::CHECKED_IN, 'That code has already been used.'],
    [Booking::COMPLETED, 'That code has already been used.'],
]);

it('still takes the code of someone who came late', function () {
    $this->booking->update(['status' => Booking::NO_SHOW]);

    expect(typed('AB23')->is($this->booking))->toBeTrue();
});
