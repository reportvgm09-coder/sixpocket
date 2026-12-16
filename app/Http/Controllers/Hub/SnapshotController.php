<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Hub\HubSnapshot;
use App\Models\Hub;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SnapshotController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var Hub $hub */
        $hub = $request->attributes->get('hub');
        $hub->update(['last_seen_at' => now()]);

        return response()->json(HubSnapshot::for($hub->club, now()));
    }
}
