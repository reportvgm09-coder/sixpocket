<?php

namespace App\Http\Controllers\Site;

use App\Booking\LiveFloor;
use App\Http\Controllers\Controller;
use App\Models\Club;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * The map's live states, polled by open homepages. Worked out at most once
 * every 5 seconds, however many phones are asking.
 */
class LiveController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $club = Club::current();
        $now = now();
        $key = "live:{$club->id}:".intdiv($now->getTimestamp(), 5);

        return response()
            ->json(Cache::remember($key, 10, fn () => LiveFloor::for($club, $now)))
            ->header('Cache-Control', 'no-store, private');
    }
}
