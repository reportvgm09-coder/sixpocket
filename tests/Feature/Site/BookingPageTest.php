<?php

use App\Models\Booking;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    Carbon::setTestNow(ist('2026-12-10 19:42'));
    $this->booking = bookingAt(station('Snooker 2'), '2026-12-10 21:00', 120);
    $this->booking->update(['quoted_paise' => 72000]);
});

it('opens only with the right token', function () {
    $code = $this->booking->code;

    $this->get("/b/{$code}")->assertNotFound();
    $this->get("/b/{$code}?k=wrong")->assertNotFound();
    $this->get("/b/{$code}?k=".str_repeat('a', 40))->assertNotFound();
    $this->get('/b/SP-ZZZZ?k='.$this->booking->access_token)->assertNotFound();
});

it('shows the booking, its status and the held line', function () {
    $this->get($this->booking->url())
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSeeInOrder([$this->booking->code, 'Snooker 2', 'Thu 10 Dec', '9:00–11:00 PM', '2 h', '₹720'])
        ->assertSee('Booked')
        ->assertSee('Your table is held for 15 minutes after the start time.')
        ->assertSee('Share on WhatsApp')
        ->assertSee('Add to calendar')
        ->assertSee('Cancel booking');
});

it('lets the customer cancel before the start', function () {
    $this->post("/b/{$this->booking->code}/cancel", ['k' => $this->booking->access_token])
        ->assertRedirect($this->booking->url())
        ->assertSessionHas('status', 'Booking cancelled.');

    expect($this->booking->fresh()->status)->toBe(Booking::CANCELLED);

    $this->get($this->booking->url())
        ->assertSee('Cancelled')
        ->assertDontSee('Cancel booking');
});

it('hides cancelling once the booking has started', function () {
    Carbon::setTestNow(ist('2026-12-10 21:01'));

    $this->get($this->booking->url())->assertOk()->assertDontSee('Cancel booking');

    $this->post("/b/{$this->booking->code}/cancel", ['k' => $this->booking->access_token])
        ->assertRedirect($this->booking->url())
        ->assertSessionHas('error', "This booking has started, so it can't be cancelled here. Please call us.");
    expect($this->booking->fresh()->status)->toBe(Booking::BOOKED);
});

it('refuses a cancel with the wrong token', function () {
    $this->post("/b/{$this->booking->code}/cancel", ['k' => 'wrong'])->assertNotFound();

    expect($this->booking->fresh()->status)->toBe(Booking::BOOKED);
});

it('gives a calendar file in India time', function () {
    $response = $this->get(route('booking.ics', ['code' => $this->booking->code, 'k' => $this->booking->access_token]))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/calendar; charset=utf-8');

    expect($response->getContent())
        ->toContain("DTSTART;TZID=Asia/Kolkata:20261210T210000\r\n")
        ->toContain("DTEND;TZID=Asia/Kolkata:20261210T230000\r\n")
        ->toContain('SUMMARY:Snooker 2 at The Six Pocket')
        ->toContain('UID:'.$this->booking->code.'@sixpocket.in');

    $this->get(route('booking.ics', ['code' => $this->booking->code, 'k' => 'wrong']))->assertNotFound();
});
