<?php

use App\Counter\StartSession;
use App\Filament\Pages\Home;
use App\Models\Club;
use App\Models\Expense;
use App\Models\User;
use App\Reports\TodaySummary;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

it('shows today\'s takings and the tables now', function () {
    Carbon::setTestNow(ist('2026-12-10 18:00'));
    owner();
    $bill = paidBill(station('Snooker 1'), 72, ['cash' => 50000]);
    walkInAt(station('Pool 2'), '2026-12-10 19:00');
    bookingAt(station('PS5 1'), '2026-12-10 20:30', phone: '+919811112222');
    Carbon::setTestNow(ist('2026-12-10 19:30'));

    $this->get('/admin')->assertOk()
        ->assertSee('Takings')
        ->assertSee('₹500')
        ->assertSee('Cash ₹500')
        ->assertSee('Pool 2')
        ->assertSee('1 of 6 playing')
        ->assertSee('0:30:00')
        ->assertSee('8:30 PM')
        ->assertSee('PS5 1');

    expect($bill->total_paise)->toBe(50000);
});

it('counts a 12:30 AM bill in tonight\'s takings', function () {
    launchClub();
    $late = paidBill(station('Snooker 1'), 60, null, ist('2026-12-11 00:30'));
    Carbon::setTestNow(ist('2026-12-11 00:45'));

    $summary = TodaySummary::for(Club::current(), now());

    expect($summary['day'])->toBe('2026-12-10')
        ->and($summary['takings']['takings_paise'])->toBe($late->total_paise);
});

it('gives each table its collection and hours, and the café by category', function () {
    Carbon::setTestNow(ist('2026-12-10 16:00'));
    owner();
    $club = Club::current();
    $first = paidBill(station('Snooker 1'), 60);
    $second = paidBill(station('Snooker 1'), 90, null, ist('2026-12-10 19:00'));
    paidBill(station('Pool 1'), 60, null, ist('2026-12-09 19:00')); // yesterday's
    walkInAt(station('PS5 1'), '2026-12-10 19:30');
    Expense::factory()->create(['spent_on' => '2026-12-10', 'amount_paise' => 85000]);
    Carbon::setTestNow(ist('2026-12-10 20:00'));

    $today = TodaySummary::for($club, now());
    $tables = collect($today['tables'])->keyBy('name');
    $cafe = $today['cafe'];

    expect($tables['Snooker 1'])->minutes->toBe(150)->state->toBe('free')
        ->and($tables['PS5 1'])->minutes->toBe(30)->since->toBe(ist('2026-12-10 19:30')->getTimestamp())->paise->toBe(0)->state->toBe('in_use')
        ->and($tables['Pool 1'])->minutes->toBe(0)->paise->toBe(0)
        ->and($tables->sum('paise') + $cafe['total']['paise'])->toBe($first->total_paise + $second->total_paise)
        ->and($cafe['categories'])->toHaveCount(1)
        ->and($cafe['categories'][0]['qty'])->toBe(2)
        ->and($cafe['categories'][0]['items'][0]['name'])->toBe('Club sandwich')
        ->and($cafe['categories'][0]['methods']['Cash'])->toBe($cafe['total']['paise'])
        ->and(array_sum($cafe['total']['methods']))->toBe($cafe['total']['paise']);

    $this->get('/admin')->assertOk()
        ->assertSee('2 h 30 m')->assertSee('₹850')
        ->assertSee('Café orders by category')->assertSee($cafe['categories'][0]['name'])->assertSee('Club sandwich')
        ->assertDontSee('Next bookings')->assertDontSee('sixPocketInsights');
});

it('says when the club PC last sent its records', function () {
    Carbon::setTestNow(ist('2026-12-10 19:42:16'));
    owner();
    giveClubAPc(null, ['last_seen_at' => ist('2026-12-10 19:42:08'), 'caught_up_at' => ist('2026-12-10 19:42:08')]);

    $this->get('/admin')->assertOk()->assertSee('Club PC: online · last sent 7:42:08 PM');

    Carbon::setTestNow(ist('2026-12-10 19:50'));
    $this->get('/admin')->assertOk()
        ->assertSee('Club PC: not in touch · last sent 7:42:08 PM')
        ->assertSee('The club PC last sent its records at 7:42 PM.', false);
});

it('says nothing about a PC when the club has none, and shows a quiet day plainly', function () {
    Carbon::setTestNow(ist('2026-12-10 12:00'));
    owner();

    $this->get('/admin')->assertOk()
        ->assertDontSee('Club PC:')
        ->assertSee('₹0')
        ->assertSee('No café orders paid yet today');
});

it('refreshes itself every 10 seconds', function () {
    Carbon::setTestNow(ist('2026-12-10 12:00'));
    owner();

    Livewire::test(Home::class)->assertSeeHtml('wire:poll.10s');
});

it('has a Tables button, and Start or the bill on each table', function () {
    $club = readyClub();
    $staff = User::factory()->staff($club)->create();
    $session = app(StartSession::class)->handle(station('Pool 1'), $staff);

    $this->actingAs(User::factory()->owner($club)->create())->get(Home::getUrl())->assertOk()
        ->assertSee(route('counter'))->assertSee('Tables')
        ->assertSee('counter?start='.station('Pool 2')->id, false)
        ->assertSee('counter?bill='.$session->bill_id, false)
        ->assertDontSee('counter?start='.station('Pool 1')->id.'"', false);
});
