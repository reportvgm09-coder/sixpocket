<?php

use App\Booking\BookingException;
use App\Booking\CancelBooking;
use App\Counter\AddMenuItem;
use App\Counter\CancelPaidBill;
use App\Counter\CheckInBooking;
use App\Counter\CountCash;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\StartSession;
use App\Counter\StopSession;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Bills\Pages\ListBills;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Resources\CashCounts\Pages\ListCashCounts;
use App\Hub\ApplyPush;
use App\Hub\TodayPause;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\CashCount;
use App\Models\Club;
use App\Models\User;
use App\Sync\SyncRow;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
});

it('finds a bill by invoice number and opens it read-only', function () {
    owner();
    $bill = paidBill(station('Snooker 1'), 72, ['cash' => 50000]);
    $other = nextPaidBill();

    Livewire::test(ListBills::class)
        ->searchTable($bill->invoice_number)
        ->assertCanSeeTableRecords([$bill])
        ->assertCanNotSeeTableRecords([$other]);

    Livewire::test(ViewBill::class, ['record' => $bill->id])
        ->assertOk()
        ->assertSee($bill->invoice_number)
        ->assertSee($bill->lines()->where('type', 'time')->value('description'))
        ->assertSee('Club sandwich')
        ->assertSee('Birthday')
        ->assertSee('CGST')
        ->assertSee('Cash')
        ->assertSee('₹500')
        ->assertSee(User::find($bill->opened_by)->name)
        ->assertSee(User::find($bill->closed_by)->name)
        ->assertSee($bill->invoiceUrl(), false)
        ->assertActionDoesNotExist('edit')
        ->assertActionDoesNotExist('delete');
});

it('finds a bill by the customer\'s name', function () {
    owner();
    $club = Club::current();
    $staff = User::factory()->staff($club)->create();
    $session = app(StartSession::class)->handle(station('Pool 1'), $staff, 'Rahul Mehta');
    $this->travel(30)->minutes();
    $rahul = app(StopSession::class)->handle($session, $staff);
    $other = nextPaidBill();

    Livewire::test(ListBills::class)
        ->searchTable('rahul')
        ->assertCanSeeTableRecords([$rahul])
        ->assertCanNotSeeTableRecords([$other]);
});

it('filters bills by status and payment method', function () {
    owner();
    $cash = paidBill(station('Snooker 1'), 60);
    $upi = paidBill(station('Pool 1'), 60, ['upi' => 18000 + 12000 - 5200]);
    $gone = nextPaidBill();
    app(CancelPaidBill::class)->handle($gone, 'Paid twice', User::find(auth()->id()));
    $open = app(OpenCafeBill::class)->handle(Club::current(), User::factory()->staff(Club::current())->create());

    Livewire::test(ListBills::class)
        ->filterTable('method', 'upi')
        ->assertCanSeeTableRecords([$upi])
        ->assertCanNotSeeTableRecords([$cash, $gone, $open]);

    Livewire::test(ListBills::class)
        ->filterTable('status', 'cancelled')
        ->assertCanSeeTableRecords([$gone])
        ->assertCanNotSeeTableRecords([$cash, $upi, $open]);

    Livewire::test(ListBills::class)
        ->filterTable('status', 'open')
        ->assertCanSeeTableRecords([$open])
        ->assertCanNotSeeTableRecords([$cash, $upi, $gone]);
});

it('shows a cancelled bill with who cancelled it and why', function () {
    $owner = owner();
    $bill = nextPaidBill();
    app(CancelPaidBill::class)->handle($bill, 'Charged the wrong table', $owner);

    Livewire::test(ViewBill::class, ['record' => $bill->id])
        ->assertSee('Cancelled')
        ->assertSee('Charged the wrong table')
        ->assertSee($owner->name);
});

it('shows a booking\'s history from the activity log', function () {
    owner();
    $b = bookingAt(station('Snooker 2'), '2026-12-11 18:00');
    Activity::record('booking.created', $b, null, ['code' => $b->code]);
    $this->travel(5)->minutes();
    app(CancelBooking::class)->handle($b, now(), User::factory()->staff(Club::current())->create(), 'Rain');

    Livewire::test(ViewBooking::class, ['record' => $b->id])
        ->assertOk()
        ->assertSee($b->code)
        ->assertSee('Snooker 2')
        ->assertSee('Booking created')
        ->assertSee('3:00 PM')
        ->assertSee('Booking cancelled')
        ->assertSee('3:05 PM')
        ->assertSee('Rain');
});

it('finds a booking by phone and cancels it with a reason', function () {
    $owner = owner();
    $b = bookingAt(station('Snooker 2'), '2026-12-11 18:00', phone: '+919811112222');
    $other = bookingAt(station('Pool 1'), '2026-12-11 18:00', phone: '+919800000009');

    Livewire::test(ListBookings::class)
        ->searchTable('98111 12222')
        ->assertCanSeeTableRecords([$b])
        ->assertCanNotSeeTableRecords([$other])
        ->callAction(TestAction::make('cancel')->table($b), ['reason' => 'Customer called'])
        ->assertHasNoFormErrors();

    expect($b->fresh())
        ->status->toBe(Booking::CANCELLED)
        ->cancel_reason->toBe('Customer called')
        ->cancelled_by->toBe($owner->id)
        ->and(Activity::where('action', 'booking.cancelled')->value('user_id'))->toBe($owner->id);
});

it('finds a booking by its code', function () {
    owner();
    $b = bookingAt(station('Snooker 2'), '2026-12-11 18:00');
    $other = bookingAt(station('Pool 1'), '2026-12-11 18:00', phone: '+919800000009');

    Livewire::test(ListBookings::class)
        ->searchTable(strtolower($b->code))
        ->assertCanSeeTableRecords([$b])
        ->assertCanNotSeeTableRecords([$other]);
});

it('needs a reason to cancel, and offers cancel only for a booked booking', function () {
    owner();
    $b = bookingAt(station('Snooker 2'), '2026-12-11 18:00');
    $done = bookingAt(station('Pool 1'), '2026-12-10 15:00', phone: '+919800000009');
    app(CheckInBooking::class)->handle($done, User::factory()->staff(Club::current())->create(), now());

    Livewire::test(ListBookings::class)
        ->callAction(TestAction::make('cancel')->table($b), ['reason' => ''])
        ->assertHasFormErrors(['reason' => 'required']);

    Livewire::test(ListBookings::class)
        ->assertActionVisible(TestAction::make('cancel')->table($b))
        ->assertActionHidden(TestAction::make('cancel')->table($done->fresh()));

    expect($b->fresh()->status)->toBe(Booking::BOOKED);
});

it('lets the owner cancel today\'s booking while the PC is offline, and a check-in on the PC still wins', function () {
    owner();
    $hub = giveClubAPc(null, ['caught_up_at' => null, 'last_seen_at' => now()->subHour()]);
    $b = bookingAt(station('Snooker 2'), '2026-12-10 18:00');
    $asThePcHasIt = SyncRow::snapshot('bookings', $b);

    expect(TodayPause::active(Club::current(), now()))->toBeTrue()
        ->and(fn () => app(CancelBooking::class)->handle($b, now()))->toThrow(BookingException::class, TodayPause::CANCEL);

    Livewire::test(ListBookings::class)
        ->callAction(TestAction::make('cancel')->table($b), ['reason' => 'They called the owner'])
        ->assertHasNoFormErrors();
    expect($b->fresh()->status)->toBe(Booking::CANCELLED);

    // meanwhile the PC checked them in, and it reaches the website now
    $this->travel(2)->minutes();
    $checkedIn = ['status' => Booking::CHECKED_IN, 'checked_in_at' => now()->format('Y-m-d H:i:s'), 'updated_at' => now()->format('Y-m-d H:i:s')] + $asThePcHasIt;
    app(ApplyPush::class)->handle($hub, [['id' => 1, 'table_name' => 'bookings', 'row_id' => $b->id, 'op' => 'upsert', 'row' => $checkedIn]]);

    expect($b->fresh()->status)->toBe(Booking::CHECKED_IN);
});

it('lists cash counts with their difference, read only', function () {
    owner();
    $club = Club::current();
    $staff = User::factory()->staff($club)->create(['name' => 'Sunil']);
    $bill = app(OpenCafeBill::class)->handle($club, $staff);
    app(AddMenuItem::class)->handle($bill, menuItem($club, 'Pot of tea', 300), $staff);
    app(PayBill::class)->handle($bill->fresh(), ['cash' => 30000], $staff);
    $this->travel(1)->minutes();
    $count = app(CountCash::class)->handle($club, 26000, 20000, 'Kept change', $staff, now());

    Livewire::test(ListCashCounts::class)
        ->assertCanSeeTableRecords([$count])
        ->assertSee('Sunil')
        ->assertSee('₹300')
        ->assertSee('₹260')
        ->assertSee('₹40 short')
        ->assertSee('₹200')
        ->assertSee('₹60')
        ->assertSee('Kept change')
        ->assertActionDoesNotExist('create')
        ->assertTableActionDoesNotExist('edit')
        ->assertTableActionDoesNotExist('delete');

    expect(CashCount::count())->toBe(1);
});

it('shows the PC freshness banner on money pages', function () {
    owner();
    giveClubAPc(null, ['caught_up_at' => ist('2026-12-10 14:42:10')]);

    foreach (['/admin/bills', '/admin/bookings', '/admin/cash-counts'] as $page) {
        $this->get($page)->assertOk()->assertSee('The club PC last sent its records at 2:42 PM.', false);
    }
});

it('keeps another club\'s bills and bookings out', function () {
    owner();
    $mine = nextPaidBill();
    $elsewhere = Club::factory()->create();
    $theirs = $mine->replicate()->forceFill(['club_id' => $elsewhere->id, 'invoice_number' => 'XX/2627/000001', 'access_token' => str_repeat('a', 40)]);
    $theirs->save();

    Livewire::test(ListBills::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs]);
    $this->get(BillResource::getUrl('view', ['record' => $theirs]))->assertNotFound();
});

it('keeps staff out of bills, bookings and cash counts', function () {
    $this->actingAs(User::factory()->staff(launchClub())->create());
    $b = bookingAt(station('Snooker 2'), '2026-12-11 18:00');

    foreach (['/admin/bills', '/admin/bookings', '/admin/cash-counts'] as $page) {
        $this->get($page)->assertForbidden();
    }
    expect(fn () => Livewire::test(ListBookings::class)->callAction(TestAction::make('cancel')->table($b), ['reason' => 'Sneaky']))
        ->toThrow(Exception::class);
    expect($b->fresh()->status)->toBe(Booking::BOOKED);
});
