<?php

use App\Billing\BillSummary;
use App\Counter\PayBill;
use App\Counter\StopSession;
use App\Models\Bill;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\KitchenSlip;
use App\Models\OutboxEntry;
use App\Models\PlaySession;
use App\Models\SessionSegment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
});

/**
 * A walk-in played and paid for on a given day.
 */
function paidGame(string $station, string $day): PlaySession
{
    $now = Carbon::getTestNow();
    $session = walkInAt(station($station), "{$day} 14:00");
    Carbon::setTestNow(ist("{$day} 15:00"));
    $bill = app(StopSession::class)->handle($session->fresh(), test()->staff);
    app(PayBill::class)->handle($bill->fresh(), ['cash' => BillSummary::for($bill->fresh())['total_paise']], test()->staff);
    Carbon::setTestNow($now);

    return $session->fresh();
}

it('removes floor records older than 90 days once sent, never one a kept row points to', function () {
    config(['sixpocket.mode' => 'hub']);

    $sent = paidGame('Snooker 1', '2026-09-10');      // 91 days ago
    OutboxEntry::query()->delete();                    // all sent
    $waiting = paidGame('Snooker 2', '2026-09-10');    // same age, still in the outbox
    $recent = paidGame('Pool 1', '2026-11-30');        // 10 days ago
    OutboxEntry::whereNotIn('row_id', [$waiting->id, $waiting->bill_id])->delete();

    $pointedAt = bookingAt(station('Pool 2'), '2026-12-08 19:00', phone: '+919800000005');
    PlaySession::whereKey($recent->id)->update(['booking_id' => $pointedAt->id]);
    $alone = bookingAt(station('Pool 2'), '2026-12-08 21:00', phone: '+919800000006');
    $upcoming = bookingAt(station('Pool 2'), '2026-12-10 21:00', phone: '+919800000007');
    OutboxEntry::query()->where('table_name', 'bookings')->delete();

    $this->artisan('sixpocket:hub-prune')->assertSuccessful();

    expect(PlaySession::find($sent->id))->toBeNull()
        ->and(Bill::find($sent->bill_id))->toBeNull()
        ->and(SessionSegment::where('play_session_id', $sent->id)->count())->toBe(0)
        ->and(DB::table('payments')->where('bill_id', $sent->bill_id)->count())->toBe(0)
        ->and(PlaySession::find($waiting->id))->not->toBeNull()
        ->and(Bill::find($waiting->bill_id))->not->toBeNull()
        ->and(PlaySession::find($recent->id))->not->toBeNull()
        ->and(Booking::find($pointedAt->id))->not->toBeNull()
        ->and(Booking::find($alone->id))->toBeNull()
        ->and(Booking::find($upcoming->id))->not->toBeNull()
        ->and(Customer::where('phone', '+919800000006')->exists())->toBeTrue() // customers are never pruned
        ->and(Customer::where('phone', '+919800000005')->exists())->toBeTrue()
        ->and(OutboxEntry::where('op', 'delete')->count())->toBe(0); // nothing is sent as a deletion
});

it('removes kitchen slips older than the PC keeps records', function () {
    config(['sixpocket.mode' => 'hub']);
    $slip = fn (int $number) => KitchenSlip::create([
        'club_id' => $this->club->id, 'bill_id' => '01JXXXXXXXXXXXXXXXXXXXXXXX', 'business_day' => now()->toDateString(), 'number' => $number,
        'kind' => KitchenSlip::ORDER, 'items' => [['qty' => 1, 'name' => 'Tea']], 'place' => 'Café',
    ]);
    Carbon::setTestNow(ist('2026-09-10 15:00'));
    $old = $slip(1);
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $new = $slip(2);

    $this->artisan('sixpocket:hub-prune')->assertSuccessful();

    expect(KitchenSlip::find($old->id))->toBeNull()->and(KitchenSlip::find($new->id))->not->toBeNull();
});

it('never prunes the website', function () {
    $old = paidGame('Snooker 1', '2026-09-10');

    $this->artisan('sixpocket:hub-prune')->assertFailed();

    expect(PlaySession::find($old->id))->not->toBeNull();
});
