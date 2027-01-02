<?php

use App\Models\OpeningHour;
use App\Models\Rate;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    Carbon::setTestNow(ist('2026-12-10 19:42'));
});

it('lists every station in map order with its state in words', function () {
    walkInAt(station('Snooker 1'), '2026-12-10 19:00', '2026-12-10 20:40');
    bookingAt(station('Snooker 2'), '2026-12-10 20:30');

    $this->get('/book')
        ->assertOk()
        ->assertSeeInOrder(['Snooker 1', 'Free at 8:40 PM', 'Snooker 2', 'Booked at 8:30 PM', 'Pool 1', 'Free now', 'Pool 2', 'PS5 1', 'PS5 2'])
        ->assertSeeText('Live · 4 of 6 free');
});

it('shows the prices from the rates', function () {
    $this->get('/book')->assertSeeInOrder(['Snooker 1', '₹360', 'Pool 1', '₹180', 'PS5 1', '₹200', 'PS5 for 2 players ₹250/hr', 'Prices include GST']);

    Rate::where('game', 'snooker')->update(['paise_per_hour' => 40000]);
    $this->get('/book')->assertSeeInOrder(['Snooker 1', '₹400']);
});

it('says when the club opens while it is closed', function () {
    Carbon::setTestNow(ist('2026-12-10 09:00'));

    $this->get('/book')
        ->assertSee('Closed · opens 11 AM')
        ->assertSee('Closed now · book ahead')
        ->assertDontSee('6 free');
});

it('shows the hours, and Call, WhatsApp and Directions only when set', function () {
    $this->get('/book')
        ->assertSee('Open daily 11 AM – 1 AM')
        ->assertDontSee('tel:', false)
        ->assertDontSee('wa.me/91', false);

    $this->club->update(['phone' => '+919876543210', 'whatsapp' => '919876543210', 'maps_url' => 'https://maps.google.com/?q=Six+Pocket']);

    $this->get('/book')
        ->assertSee('href="tel:+919876543210"', false)
        ->assertSee('href="https://wa.me/919876543210"', false)
        ->assertSee('href="https://maps.google.com/?q=Six+Pocket"', false);
});

it('groups days with different hours', function () {
    OpeningHour::where('club_id', $this->club->id)->whereIn('weekday', [Carbon::SATURDAY, Carbon::SUNDAY])->update(['opens_at' => '10:00', 'closes_at' => '02:00']);
    OpeningHour::where('club_id', $this->club->id)->where('weekday', Carbon::TUESDAY)->update(['closed' => true]);

    $this->get('/book')->assertSeeInOrder(['Mon 11 AM – 1 AM', 'Tue closed', 'Wed–Fri 11 AM – 1 AM', 'Sat–Sun 10 AM – 2 AM']);
});

it('lists café items shown on the website', function () {
    menuItem($this->club, 'Cold coffee', 90);
    menuItem($this->club, 'Secret shake', 150)->update(['on_website' => false]);

    $this->get('/book')->assertSee('Cold coffee')->assertSee('₹90')->assertDontSee('Secret shake')->assertSee('Full menu');
});

it('tells search engines what the club is', function () {
    $this->club->update(['phone' => '+919876543210']);

    $html = $this->get('/book')->getContent();
    preg_match('#<script type="application/ld\+json">(.+?)</script>#s', $html, $m);
    $data = json_decode($m[1], true);

    expect($data['@type'])->toBe('LocalBusiness')
        ->and($data['name'])->toBe('The Six Pocket')
        ->and($data['telephone'])->toBe('+919876543210')
        ->and($data['openingHours'])->toContain('Mo 11:00-01:00');
    expect($html)->toContain('<meta name="description"');
});

it('gives the map its data, with no customer names', function () {
    bookingAt(station('Snooker 2'), '2026-12-10 20:30');

    $html = $this->get('/book')->assertOk()->getContent();
    preg_match('#<script type="application/json" id="sp-data">(.+?)</script>#s', $html, $m);
    $data = json_decode($m[1], true);

    expect($data['stations'])->toHaveCount(6)
        ->and($data['stations'][0])->toMatchArray(['name' => 'Snooker 1', 'slug' => 'snooker-1', 'game' => 'snooker', 'x' => 85, 'y' => 158, 'w' => 220, 'h' => 120, 'label' => 'left'])
        ->and($data['rates'])->toBe(['snooker' => 36000, 'pool' => 18000, 'ps5' => ['single' => 20000, 'double' => 25000]])
        ->and(array_column($data['dates'], 'date'))->toBe(['2026-12-10', '2026-12-11', '2026-12-12'])
        ->and($data['dates'][0]['top'])->toBe('Today')
        ->and($data['durations'])->toBe([60, 90, 120, 180])
        ->and($data['live']['stations'])->toHaveCount(6)
        ->and($data['csrf'])->not->toBeEmpty();
    expect($html)->not->toContain('Amit');
});

it('tells people without JavaScript to call or WhatsApp', function () {
    $this->get('/book')->assertSee('Call or WhatsApp to book');
});

it('gives a shared link a title and a picture, and the tab an icon', function () {
    $this->get('/book')
        ->assertSee('<meta property="og:title"', false)
        ->assertSee(asset('images/share.jpg'), false)
        ->assertSee('rel="icon"', false);

    expect(getimagesize(public_path('images/share.jpg')))->toMatchArray([0 => 1200, 1 => 630])
        ->and(filesize(public_path('favicon.ico')))->toBeGreaterThan(0);
});
