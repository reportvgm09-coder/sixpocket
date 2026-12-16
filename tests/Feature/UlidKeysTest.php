<?php

use App\Models\Activity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

it('gives bookings, sessions, bills and their rows ULID keys', function () {
    readyClub();
    Carbon::setTestNow(ist('2026-12-10 19:00'));
    $session = walkInAt(station('Snooker 1'), '2026-12-10 19:00');
    $booking = bookingAt(station('Pool 1'), '2026-12-10 21:00');

    foreach ([$session, $session->bill, $session->segments->first(), $booking, Activity::first()] as $row) {
        expect(Str::isUlid((string) $row->getKey()))->toBeTrue();
    }
    expect($session->bill_id)->toBe($session->bill->id);
});
