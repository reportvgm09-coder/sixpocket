<?php

namespace App\Livewire\Concerns;

use App\Counter\BookingClash;
use App\Counter\CounterException;
use App\Hub\CounterRequests;
use App\Models\Booking;
use App\Models\CounterRequest;
use App\Models\Hub;
use App\Support\Mode;
use Livewire\Attributes\Locked;

/**
 * The same screen on the website, for a club whose counter is the club PC:
 * every button asks the PC, and the page waits for its answer.
 */
trait AsksClubPc
{
    /** What the club PC was asked and hasn't answered. */
    #[Locked]
    public ?string $requestId = null;

    /** The method that takes the answer. */
    #[Locked]
    public string $requestThen = 'say';

    /**
     * Whether this is the website's counter for a club whose counter is the
     * club PC: floor changes made here would never reach the PC.
     */
    private function runsOnPc(): bool
    {
        return Mode::isCloud() && $this->club()->hasHub();
    }

    /** Why the club PC can't be asked now, or null. */
    private function cannotAsk(): ?string
    {
        /** @var Hub $hub */
        $hub = $this->club()->hub()->first();

        return match (true) {
            ! CounterRequests::canAsk($hub) => 'Update the club PC app first.',
            $hub->last_seen_at === null || $hub->last_seen_at->lt(now()->subSeconds((int) config('sixpocket.hub.pause_after_seconds'))) => 'The club PC isn’t answering. Do it at the counter.',
            default => null,
        };
    }

    /** One question at a time: a page loaded again goes on waiting for the last. */
    private function pendingRequest(): ?CounterRequest
    {
        $request = $this->requestId
            ? CounterRequest::find($this->requestId)
            : CounterRequest::where('club_id', $this->club()->id)->where('user_id', $this->user()->id)
                ->whereIn('status', [CounterRequest::WAITING, CounterRequest::TAKEN])->latest('id')->first();

        return $request ? app(CounterRequests::class)->check($request) : null;
    }

    /** @param  array<string, mixed>  $input */
    private function askPc(string $name, array $input, string $then): void
    {
        if ($this->pendingRequest()?->isPending()) {
            throw new CounterException('Waiting for the club PC.');
        }
        if ($why = $this->cannotAsk()) {
            throw new CounterException($why);
        }

        $this->requestId = app(CounterRequests::class)->ask($this->club(), $this->user(), $name, $input)->id;
        $this->requestThen = $then;
    }

    /** On every refresh: has the PC answered? */
    private function takeAnswer(): void
    {
        $request = $this->pendingRequest();
        if ($request?->isPending()) {
            $this->requestId = $request->id;

            return;
        }
        if ($this->requestId === null) {
            return;
        }
        $then = $this->requestThen;
        $this->reset('requestId', 'requestThen');

        match ($request?->status) {
            CounterRequest::DONE => $this->guard(fn () => $this->{$then}($request->result ?? [])),
            CounterRequest::REFUSED => $this->refusedByPc($request),
            default => $this->toast('The club PC isn’t answering. Do it at the counter.', 'error'),
        };
    }

    private function refusedByPc(CounterRequest $request): void
    {
        $clash = $request->result['clash'] ?? null;
        $booking = $clash ? Booking::where('club_id', $this->club()->id)->with('station', 'customer')->find($clash['booking_id']) : null;

        // Moving the booking is done at the counter, so no other table is offered.
        $booking && in_array($this->sheet, ['match', 'players'], true)
            ? $this->showClash(new BookingClash($booking, null))
            : $this->toast((string) $request->error, 'error');
    }
}
