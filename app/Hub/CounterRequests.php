<?php

namespace App\Hub;

use App\Models\Club;
use App\Models\CounterRequest;
use App\Models\Customer;
use App\Models\Hub;
use App\Models\User;

/**
 * The website's side of asking the club PC to do something: ask, hand it
 * over with the next sync, and take the answer.
 */
final class CounterRequests
{
    /** @param  array<string, mixed>  $input  as App\Counter\Actions takes it */
    public function ask(Club $club, User $by, string $name, array $input): CounterRequest
    {
        $this->watching($club);

        // The PC numbers customers its own way, so members go by phone number.
        if (isset($input['players'])) {
            $phones = Customer::whereIn('id', array_filter($input['players']))->pluck('phone', 'id');
            $input['players'] = array_map(fn ($id) => $id ? ($phones[$id] ?? '') : null, array_values($input['players']));
        }

        return CounterRequest::create([
            'club_id' => $club->id, 'user_id' => $by->id, 'name' => $name, 'input' => $input, 'status' => CounterRequest::WAITING,
        ]);
    }

    /** Someone has the Tables page open: the PC looks every second for a while. */
    public function watching(Club $club): void
    {
        Hub::where('club_id', $club->id)->whereNull('revoked_at')
            ->update(['watched_until' => now()->addSeconds((int) config('sixpocket.hub.watch_seconds'))]);
    }

    /** The request as it is now; one the PC never took is given up. */
    public function check(CounterRequest $request): CounterRequest
    {
        $this->expire($request->club_id);

        return $request->refresh();
    }

    /**
     * What the PC should do now. One it was given but hasn't answered goes
     * again, in case it never arrived: the PC knows the ones it has done.
     *
     * @return list<array{id: string, user_id: int, name: string, input: array<string, mixed>, age: int}>
     */
    public function handOver(Hub $hub): array
    {
        if (! self::canAsk($hub)) {
            return [];
        }
        $this->expire($hub->club_id);

        $requests = CounterRequest::where('club_id', $hub->club_id)->whereIn('status', [CounterRequest::WAITING, CounterRequest::TAKEN])
            ->orderBy('id')->limit(20)->get();

        return $requests->filter(fn (CounterRequest $r) => $r->status === CounterRequest::TAKEN
                // expired by someone's page in this very moment: then it isn't handed over
                || CounterRequest::whereKey($r->id)->where('status', CounterRequest::WAITING)->update(['status' => CounterRequest::TAKEN]) === 1)
            ->map(fn (CounterRequest $r) => [
                'id' => $r->id, 'user_id' => $r->user_id, 'name' => $r->name, 'input' => $r->input,
                'age' => max(0, (int) $r->created_at->diffInSeconds(now())),
            ])->values()->all();
    }

    /** @param  list<array{id: string, status: string, error: ?string, result: ?array<string, mixed>}>  $answers */
    public function answered(Hub $hub, array $answers): void
    {
        foreach ($answers as $answer) {
            CounterRequest::where('club_id', $hub->club_id)->whereIn('status', [CounterRequest::WAITING, CounterRequest::TAKEN])->find($answer['id'])
                ?->update([
                    'status' => $answer['status'] === CounterRequest::DONE ? CounterRequest::DONE : CounterRequest::REFUSED,
                    'error' => $answer['error'] ?? null, 'result' => $answer['result'] ?? null, 'answered_at' => now(),
                ]);
        }
    }

    public static function isWatched(Hub $hub): bool
    {
        return $hub->watched_until !== null && $hub->watched_until->isFuture();
    }

    /** The app on the PC is new enough to be asked. */
    public static function canAsk(Hub $hub): bool
    {
        return version_compare((string) $hub->app_version, (string) config('sixpocket.hub.website_tables_version'), '>=');
    }

    private function expire(int $clubId): void
    {
        CounterRequest::where('club_id', $clubId)->where('status', CounterRequest::WAITING)
            ->where('created_at', '<', now()->subSeconds((int) config('sixpocket.hub.request_seconds')))
            ->update(['status' => CounterRequest::EXPIRED]);
    }
}
