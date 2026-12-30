<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Hub\ApplyPush;
use App\Hub\ChangesSince;
use App\Hub\CounterRequests;
use App\Hub\RefusedRow;
use App\Models\Hub;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The PC's check-in: it sends what it has waiting and gets what changed.
 * Everything here runs on the website's clock; the PC's clock is only
 * compared on the PC itself.
 */
class SyncController extends Controller
{
    public function __invoke(Request $request, ApplyPush $push, CounterRequests $requests): JsonResponse
    {
        /** @var Hub $hub */
        $hub = $request->attributes->get('hub');

        $data = $request->validate([
            'outbox' => ['present', 'array', 'max:'.(int) config('sixpocket.hub.batch')],
            'outbox.*.id' => ['required', 'integer'],
            'outbox.*.table_name' => ['required', 'string', 'max:40'],
            'outbox.*.row_id' => ['required', 'string', 'max:26'],
            'outbox.*.op' => ['required', 'in:upsert,delete'],
            'outbox.*.row' => ['nullable', 'array'],
            'cursor' => ['required', 'integer', 'min:0'],
            'pending' => ['required', 'integer', 'min:0'],
            'app_version' => ['required', 'string', 'max:20'],
            'clock' => ['nullable', 'string', 'max:30'],
            'answers' => ['sometimes', 'array', 'max:50'],
            'answers.*.id' => ['required', 'string', 'max:26'],
            'answers.*.status' => ['required', 'in:done,refused'],
            'answers.*.error' => ['nullable', 'string'],
            'answers.*.result' => ['nullable', 'array'],
        ]);

        // the cursor the PC sends is how far it has fetched and applied
        $contact = ['last_seen_at' => now(), 'app_version' => $data['app_version'], 'pending' => $data['pending'], 'cursor' => max((int) $hub->cursor, $data['cursor'])];

        if (version_compare($data['app_version'], (string) config('sixpocket.hub.min_pc_version'), '<')) {
            $hub->update($contact);

            return response()->json(['error' => 'update_needed', 'message' => 'Update needed'], 426);
        }

        try {
            $result = $push->handle($hub, $request->input('outbox', []));
        } catch (RefusedRow $e) {
            $entry = collect($request->input('outbox'))->firstWhere('id', $e->entryId);
            Log::error('Club PC sync refused a row', ['hub' => $hub->id, 'club' => $hub->club_id, 'message' => $e->getMessage(), 'entry' => $entry]);
            $hub->update($contact);

            return response()->json(['error' => 'refused', 'message' => $e->getMessage(), 'entry' => $e->entryId], 409);
        }

        $hub->update($contact + ($data['pending'] === 0 ? ['caught_up_at' => now()] : []));
        // after the rows, so whoever is waiting sees them with the answer
        $requests->answered($hub, $data['answers'] ?? []);

        return response()->json($result + ChangesSince::for($hub, $data['cursor']) + [
            'requests' => $requests->handOver($hub),
            'fast' => CounterRequests::isWatched($hub),
            'server_time' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}
