<?php

namespace App\Http\Controllers\Site;

use App\Booking\BookingDetails;
use App\Booking\CancelBooking;
use App\Credit\Balance;
use App\Http\Controllers\Controller;
use App\Hub\TodayPause;
use App\Members\CurrentMember;
use App\Models\Bill;
use App\Models\Booking;
use App\Models\Membership;
use App\Models\PlaySession;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * What a signed-in member sees about themselves at this club.
 */
final class AccountController extends Controller
{
    private const VISITS = 50;

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $membership = CurrentMember::get($request);
        if (! $membership) {
            return redirect()->route('member.login');
        }

        $now = now();
        $mine = ['club_id' => $membership->club_id, 'customer_id' => $membership->customer_id];

        return response()->view('site.member.account', [
            'club' => $membership->club,
            'customer' => $membership->customer,
            'label' => $membership->customer->memberLabel($membership->club_id),
            'bookings' => Booking::where($mine)->where('status', Booking::BOOKED)->where('ends_at', '>', $now)
                ->with('station', 'club')->orderBy('starts_at')->get()
                ->map(fn (Booking $booking) => [
                    'details' => BookingDetails::for($booking),
                    'key' => $booking->access_token,
                    'cancel' => $now->lessThan($booking->starts_at) && ! CancelBooking::pausedFor($booking, $now),
                    'note' => $now->lessThan($booking->starts_at) ? TodayPause::CANCEL : null,
                ]),
            'visits' => $this->visits($membership),
            'balance' => Balance::of($membership->club, $membership->customer),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Their bills, and the games they played that someone else paid for.
     * Nobody else is named.
     *
     * @return Collection<int, array{at: CarbonInterface, bill: ?Bill, station: ?string}>
     */
    private function visits(Membership $member): Collection
    {
        $bills = Bill::where('club_id', $member->club_id)->where('customer_id', $member->customer_id)->where('status', Bill::PAID)
            ->orderByDesc('paid_at')->orderByDesc('id')->limit(self::VISITS)->get();
        $games = $member->customer->games()->where('play_sessions.club_id', $member->club_id)->whereNotNull('ended_at')->with('station')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bills')->where('customer_id', $member->customer_id)->where('status', Bill::PAID)
                ->where(fn ($q) => $q->whereColumn('bills.id', 'play_sessions.bill_id')->orWhereColumn('bills.split_from_id', 'play_sessions.bill_id')))
            ->orderByDesc('started_at')->limit(self::VISITS)->get();

        return $bills->toBase()->map(fn (Bill $bill) => ['at' => $bill->paid_at, 'bill' => $bill, 'station' => null])
            ->concat($games->toBase()->map(fn (PlaySession $game) => ['at' => $game->started_at, 'bill' => null, 'station' => $game->station->name]))
            ->sortByDesc('at')->take(self::VISITS)->values();
    }
}
