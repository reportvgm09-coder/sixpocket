<?php

use App\Filament\Pages\GstReport as GstReportPage;
use App\Filament\Pages\Takings as TakingsPage;
use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
});

it('shows this month\'s takings by default', function () {
    owner();
    $bill = paidBill(station('Snooker 1'), 72, ['cash' => 50000]);

    Livewire::test(TakingsPage::class)
        ->assertSet('from', '2026-12-01')
        ->assertSet('to', '2026-12-10')
        ->assertSee('₹500')
        ->assertSee('Takings minus expenses');

    expect($bill->total_paise)->toBe(50000);
});

it('moves the range with the presets', function () {
    owner();

    Livewire::test(TakingsPage::class)
        ->call('preset', 'yesterday')->assertSet('from', '2026-12-09')->assertSet('to', '2026-12-09')
        ->call('preset', 'today')->assertSet('from', '2026-12-10')->assertSet('to', '2026-12-10')
        ->call('preset', 'last_month')->assertSet('from', '2026-11-01')->assertSet('to', '2026-11-30')
        ->call('preset', 'this_month')->assertSet('from', '2026-12-01')->assertSet('to', '2026-12-10');
});

it('refuses a range that ends before it starts', function () {
    owner();

    Livewire::test(TakingsPage::class)
        ->set('from', '2026-12-10')->set('to', '2026-12-01')
        ->assertSet('to', '2026-12-10');
});

it('downloads the takings as CSV', function () {
    owner();
    paidBill();

    Livewire::test(TakingsPage::class)->callAction('csv')->assertFileDownloaded('takings-2026-12-01-to-2026-12-10.csv');
});

it('shows last month\'s GST report by default, and downloads it', function () {
    owner();

    Livewire::test(GstReportPage::class)
        ->assertSet('from', '2026-11-01')
        ->assertSet('to', '2026-11-30')
        ->assertSee('No invoices')
        ->assertSee('By the date on each invoice, so a bill paid after midnight is in the next day.')
        ->callAction('csv')->assertFileDownloaded('gst-2026-11-01-to-2026-11-30.csv');
});

it('warns on the money pages when the club PC is behind', function () {
    owner();
    giveClubAPc(null, ['caught_up_at' => ist('2026-12-10 14:42:10')]);

    $this->get('/admin/takings')->assertOk()
        ->assertSee('The club PC last sent its records at 2:42 PM.', false);
    $this->get('/admin/gst-report')->assertOk()->assertSee('The club PC last sent its records', false);
    $this->get('/admin/expenses')->assertOk()->assertSee('The club PC last sent its records', false);
    $this->get('/admin/stations')->assertOk()->assertDontSee('The club PC last sent its records', false);
});

it('keeps staff out of the reports', function () {
    $this->actingAs(User::factory()->staff(launchClub())->create());

    $this->get('/admin/takings')->assertForbidden();
    $this->get('/admin/gst-report')->assertForbidden();
    expect(Club::current())->not->toBeNull();
});
