<?php

use App\Counter\AddMenuItem;
use App\Counter\CountCash;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\StartSession;
use App\Filament\Pages\Home;
use App\Models\Club;
use App\Models\Expense;
use App\Models\User;
use App\Reports\TodaySummary;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

it('shows today\'s takings, the floor and the next bookings', function () {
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
        ->assertSee('playing 0:30')
        ->assertSee('8:30 PM')
        ->assertSee('PS5 1')
        ->assertSee('Amit');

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

it('shows open bills, today\'s expenses and the last cash count', function () {
    Carbon::setTestNow(ist('2026-12-10 16:00'));
    owner();
    $club = Club::current();
    $staff = User::factory()->staff($club)->create();
    $paid = app(OpenCafeBill::class)->handle($club, $staff);
    app(AddMenuItem::class)->handle($paid, menuItem($club, 'Pot of tea', 300), $staff);
    app(PayBill::class)->handle($paid->fresh(), ['cash' => 30000], $staff);
    app(CountCash::class)->handle($club, 26000, 20000, null, $staff, now()); // ₹40 short
    $open = app(OpenCafeBill::class)->handle($club, $staff);
    app(AddMenuItem::class)->handle($open, menuItem($club, 'Club sandwich', 120), $staff);
    Expense::factory()->create(['spent_on' => '2026-12-10', 'amount_paise' => 85000]);
    Expense::factory()->create(['spent_on' => '2026-12-09', 'amount_paise' => 99900]);
    Carbon::setTestNow(ist('2026-12-10 17:00'));

    $this->get('/admin')->assertOk()
        ->assertSee('1 open bill · ₹120')
        ->assertSee('Expenses today ₹850')
        ->assertSee('Last cash count 4:00 PM: ₹40 short');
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
        ->assertSee('No more bookings today');
});

it('refreshes itself every 30 seconds', function () {
    Carbon::setTestNow(ist('2026-12-10 12:00'));
    owner();

    Livewire::test(Home::class)->assertSeeHtml('wire:poll.30s');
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
