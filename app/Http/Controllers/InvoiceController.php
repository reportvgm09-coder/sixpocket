<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A paid bill's GST tax invoice, for the customer. The link carries a long
 * random token, so no sign-in is needed; it is kept out of search engines.
 */
class InvoiceController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $bill = Bill::where('access_token', $token)->whereIn('status', [Bill::PAID, Bill::CANCELLED])
            ->with('club', 'lines', 'payments')->firstOrFail();

        return response()
            ->view('invoice', [
                'bill' => $bill,
                'club' => $bill->club,
                'lines' => $bill->lines,
                'taxByRate' => $bill->taxByRate(),
                'print' => $request->boolean('print'),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
