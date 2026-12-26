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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What a signed-in member sees about themselves at this club.
 */
final class AccountController extends Controller
{
    private const BILLS = 50;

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
            'bills' => Bill::where($mine)->where('status', Bill::PAID)
                ->orderByDesc('paid_at')->orderByDesc('id')->limit(self::BILLS)->get(),
            'balance' => Balance::of($membership->club, $membership->customer),
        ])->header('Cache-Control', 'no-store, private');
    }
}
