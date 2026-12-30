<?php

namespace App\Hub;

use App\Booking\BookingException;
use App\Counter\Actions;
use App\Counter\BookingClash;
use App\Counter\CounterException;
use App\Models\Activity;
use App\Models\Club;
use App\Models\CounterRequest;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The club PC's side: does what the website asked, once, as the person who
 * asked, and keeps the answer until the website has it.
 */
final class RunRequests
{
    public function __construct(private Actions $actions) {}

    /** @param  list<array{id: string, user_id: int, name: string, input: array<string, mixed>, age: int}>  $requests */
    public function handle(array $requests): void
    {
        foreach ($requests as $request) {
            // Done before, and the website didn't get the answer: say it again.
            if (CounterRequest::whereKey($request['id'])->update(['sent_at' => null]) === 0) {
                $this->run($request);
            }
        }
    }

    /** @return Collection<int, CounterRequest> */
    public function unsent(): Collection
    {
        return CounterRequest::whereNull('sent_at')->orderBy('id')->limit(50)->get();
    }

    /** @param  array{id: string, user_id: int, name: string, input: array<string, mixed>, age: int}  $request */
    private function run(array $request): void
    {
        // The work and the note that it was done are kept together, or neither.
        DB::transaction(function () use ($request) {
            $answer = ['status' => CounterRequest::REFUSED, 'error' => null, 'result' => null];

            try {
                $answer['result'] = DB::transaction(fn () => $this->act($request));
                $answer['status'] = CounterRequest::DONE;
            } catch (BookingClash $clash) {
                $answer['error'] = $clash->getMessage();
                $answer['result'] = ['clash' => ['booking_id' => $clash->booking->id, 'alternative_id' => $clash->alternative?->id]];
            } catch (CounterException|BookingException $e) {
                $answer['error'] = $e->getMessage();
            } catch (ModelNotFoundException) {
                $answer['error'] = 'That isn’t there any more. Look at the tables again.';
            } catch (Throwable $e) {
                Log::error('A request from the website failed', ['name' => $request['name'], 'exception' => $e]);
                $answer['error'] = 'The club PC couldn’t do that. Do it at the counter.';
            }

            CounterRequest::create([
                'id' => $request['id'], 'club_id' => Club::current()->id, 'user_id' => $request['user_id'], 'name' => $request['name'],
                'input' => [], 'answered_at' => now(), ...$answer,
            ]);
        });
    }

    /** @return array<string, mixed> */
    private function act(array $request): array
    {
        if ($request['age'] > (int) config('sixpocket.hub.request_seconds')) {
            throw new CounterException('The club PC got this too late. Nothing was done.');
        }

        $user = User::find($request['user_id']);
        if (! $user || ! $user->active || $user->roleIn(Club::current()) === null) {
            throw new CounterException('Your login doesn’t work at this club any more.');
        }

        $input = $request['input'];
        if (isset($input['players'])) {
            $input['players'] = array_map(fn (?string $phone) => $phone === null ? null : (Customer::where('phone', $phone)->value('id')
                ?? throw new CounterException('The club PC doesn’t know that member yet. Try again in a moment.')), $input['players']);
        }

        return Activity::askedFrom(Actions::WEBSITE, fn () => $this->actions->run(
            $request['name'], $input, $user, now()->subSeconds($request['age']), Actions::WEBSITE,
        ));
    }
}
