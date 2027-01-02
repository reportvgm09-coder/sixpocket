<?php

namespace App\Livewire\Concerns;

use App\Counter\BookingClash;
use App\Counter\BookingCodeCheck;
use App\Counter\CounterBoard;
use App\Counter\CounterException;
use App\Counter\MoveBooking;
use App\Enums\Game;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\PlaySession;
use App\Models\SessionPlayer;
use App\Models\Station;
use App\Support\IndianMobile;
use Livewire\Attributes\Locked;

/**
 * The counter's steps to start a table: the booking code (when it is
 * booked), the kind of match, and the players of a members match.
 */
trait StartsMatches
{
    /** The booking this table starts for. */
    #[Locked]
    public ?string $startBookingId = null;

    /** The code as typed; checked again when the table starts. */
    public string $code = '';

    #[Locked]
    public bool $codeSkipped = false;

    /** Minutes from now a walk-in expects to play; empty means open. */
    public int|string $expectedMinutes = '';

    /** PS5, non-members: "single" or "double". */
    public string $mode = 'single';

    /**
     * The players picked: a member's customer id, 0 for a guest, null for
     * nobody yet. In teams the first two are Team A.
     *
     * @var list<?int>
     */
    #[Locked]
    public array $players = [];

    /** The player the next pick fills. */
    #[Locked]
    public int $place = 0;

    public string $playerSearch = '';

    /** The running game whose players are being changed, or null when starting. */
    #[Locked]
    public ?string $editingSessionId = null;

    /**
     * The booking a walk-in would run into, found on Start.
     *
     * @var array{booking_id: string, alternative_id: ?int, message: string}|null
     */
    #[Locked]
    public ?array $clash = null;

    // ---------- step 1: the code ----------

    public function openStart(int $stationId): void
    {
        $station = $this->station($stationId);
        $row = collect(CounterBoard::for($this->club(), now())['stations'])->firstWhere('id', $station->id);
        $this->beginStart($station, $row['state'] === 'booked' ? $row['next']['id'] : null);
    }

    /** From a booking's own sheet: early, late, or a no-show who came after all. */
    public function startBooking(string $bookingId): void
    {
        $booking = $this->booking($bookingId);
        $this->beginStart($booking->station, $booking->id);
    }

    private function beginStart(Station $station, ?string $bookingId): void
    {
        $this->guard(function () use ($station, $bookingId) {
            if ($station->openSession()) {
                throw new CounterException("{$station->name} is already playing.");
            }
            $this->open($bookingId ? 'code' : 'match', station: $station);
            $this->reset('startBookingId', 'code', 'codeSkipped', 'mode', 'expectedMinutes', 'players', 'place', 'playerSearch', 'editingSessionId');
            $this->startBookingId = $bookingId;
        });
    }

    /** On a free table: someone who booked it for later has come early. */
    public function askCode(): void
    {
        $this->step('code');
        $this->code = '';
    }

    public function checkCode(): void
    {
        $this->guard(function () {
            $booking = app(BookingCodeCheck::class)->find($this->station($this->stationId), $this->code, now());
            $this->codeSkipped = false;
            $this->useBooking($booking);
        });
    }

    public function skipCode(): void
    {
        if ($this->startBookingId === null) {
            return;
        }
        $this->code = '';
        $this->codeSkipped = true;
        $this->useBooking($this->booking($this->startBookingId));
    }

    private function useBooking(Booking $booking): void
    {
        $this->startBookingId = $booking->id;
        $this->mode = $booking->mode->value ?? 'single';
        $this->step('match');
    }

    // ---------- step 2: the kind of match ----------

    public function startNonMembers(): void
    {
        $this->startMatch(PlaySession::NON_MEMBERS);
    }

    public function membersMatch(): void
    {
        $station = $this->station($this->stationId);
        $this->players = $station->game === Game::Ps5 && $this->mode === 'single' ? [null] : [null, null];
        $this->place = 0;

        $booker = $this->startBookingId ? $this->booking($this->startBookingId)->customer : null;
        if ($booker?->isMember($this->club()->id)) {
            $this->fillPlace($booker->id);
        }
        $this->step('players');
    }

    // ---------- step 3: the players ----------

    public function pickPlace(int $place): void
    {
        $this->place = max(0, min($place, count($this->players) - 1));
    }

    public function choosePlayer(int $customerId): void
    {
        $this->guard(function () use ($customerId) {
            $customer = Customer::findOrFail($customerId);
            if (in_array($customer->id, $this->players, true)) {
                throw new CounterException("{$customer->displayName()} is already in.");
            }
            if (! $customer->isMember($this->club()->id)) {
                throw new CounterException("{$customer->displayName()} isn’t a member.");
            }
            $this->fillPlace($customer->id);
        });
    }

    public function chooseGuest(): void
    {
        $this->fillPlace(0);
    }

    /** Fills the picked place and moves on to the next empty one. */
    private function fillPlace(int $player): void
    {
        $players = $this->players;
        $players[$this->place] = $player;
        $this->players = $players;
        $empty = array_search(null, $players, true);
        $this->place = $empty === false ? $this->place : $empty;
        $this->playerSearch = '';
        $this->clash = null;
    }

    public function addTwo(): void
    {
        if (count($this->players) === 2 && ! $this->onPs5()) {
            $this->players = [...$this->players, null, null];
            $this->place = (int) array_search(null, $this->players, true);
        }
    }

    public function backToTwo(): void
    {
        $this->players = array_slice($this->players, 0, 2);
        $this->pickPlace($this->place);
    }

    /** PS5: a second player, at the price for two. */
    public function addOne(): void
    {
        if (count($this->players) === 1 && $this->onPs5()) {
            $this->players = [...$this->players, null];
            $this->place = (int) array_search(null, $this->players, true);
        }
    }

    public function backToOne(): void
    {
        if ($this->onPs5()) {
            $this->players = array_slice($this->players, 0, 1);
            $this->place = 0;
        }
    }

    private function onPs5(): bool
    {
        return $this->station($this->stationId)->game === Game::Ps5;
    }

    public function startMembers(): void
    {
        $empty = array_search(null, $this->players, true);
        if ($empty !== false) {
            $this->toast('Pick player '.($empty + 1).', or add a guest.', 'error');

            return;
        }

        if ($this->editingSessionId) {
            $this->perform('players', ['session_id' => $this->editingSessionId, 'players' => $this->pickedPlayers()], 'closeAndSay');

            return;
        }
        $this->startMatch(PlaySession::MEMBERS);
    }

    /** From the running game's menu. */
    public function editPlayers(): void
    {
        $station = $this->station($this->stationId);
        $session = $station->openSession();
        if (! $session) {
            $this->closeSheet();

            return;
        }
        $this->open('players', station: $station);
        $this->reset('startBookingId', 'code', 'codeSkipped', 'playerSearch', 'place');
        $this->editingSessionId = $session->id;
        $known = $session->match_kind === PlaySession::MEMBERS ? $session->players : collect(); // "Player 2" isn't a pick
        $this->players = $known->map(fn (SessionPlayer $p) => $p->isGuest() ? 0 : $p->customer_id)->all()
            ?: ($station->game === Game::Ps5 ? [null] : [null, null]);
    }

    // ---------- starting ----------

    /** Past the clash warning: play on, and sort the booking out later. */
    public function startAnyway(): void
    {
        $this->startMatch($this->kindOnScreen(), ['allow_clash' => true]);
    }

    public function startUntilClash(): void
    {
        $this->startMatch($this->kindOnScreen(), ['until' => $this->clashBooking()->starts_at->toIso8601String()]);
    }

    public function moveClashAndStart(): void
    {
        $booking = $this->clashBooking();
        $to = $this->station($this->clash['alternative_id']);

        $this->attempt(function () use ($booking, $to) {
            app(MoveBooking::class)->handle($booking, $to, $this->user(), now());
            $this->toast('Moved '.self::bookingOf($booking)." to {$to->name}.");
            $this->startMatch($this->kindOnScreen());
        });
    }

    private function kindOnScreen(): string
    {
        return $this->sheet === 'players' ? PlaySession::MEMBERS : PlaySession::NON_MEMBERS;
    }

    /** @param  array<string, mixed>  $clashAnswer */
    private function startMatch(string $kind, array $clashAnswer = []): void
    {
        $station = $this->station($this->stationId);
        $late = $this->startBookingId && $this->booking($this->startBookingId)->status === Booking::NO_SHOW;

        $this->perform('start', $clashAnswer + [
            'station_id' => $station->id, 'match' => $kind,
            'booking_id' => $this->startBookingId, 'code' => $this->startBookingId && $this->code !== '' ? $this->code : null,
            'code_skipped' => $this->codeSkipped, 'late_arrival' => $late,
            'players' => $kind === PlaySession::MEMBERS ? $this->pickedPlayers() : [],
            'mode' => $station->game === Game::Ps5 ? $this->mode : null,
            'minutes' => ctype_digit((string) $this->expectedMinutes) ? (int) $this->expectedMinutes : null,
        ], 'closeAndSay');
    }

    /** @return list<?int> as the actions take them: null is a guest */
    private function pickedPlayers(): array
    {
        return array_map(fn (?int $id) => $id ?: null, $this->players);
    }

    /** Keeps the sheet open with the clash and the ways out of it. */
    private function showClash(BookingClash $clash): void
    {
        $this->clash = ['booking_id' => $clash->booking->id, 'alternative_id' => $clash->alternative?->id, 'message' => $clash->getMessage()];
    }

    private function clashBooking(): Booking
    {
        abort_unless($this->clash, 404);

        return $this->booking($this->clash['booking_id']);
    }

    /** The next step, on the same table. */
    private function step(string $sheet): void
    {
        $this->sheet = $sheet;
        $this->clash = null;
    }

    // ---------- what the sheets show ----------

    /** @return array<string, mixed> */
    private function startData(): array
    {
        $station = $this->station($this->stationId);

        return ['station' => $station, 'startBooking' => $this->startBookingId ? $this->booking($this->startBookingId) : null]
            + ($this->sheet === 'players' ? $this->playersData($station) : []) + $this->clashData();
    }

    private function playersData(Station $station): array
    {
        $playing = SessionPlayer::where('club_id', $this->club()->id)->whereNotNull('customer_id')
            ->whereHas('session', fn ($q) => $q->whereNull('ended_at')->when($this->editingSessionId, fn ($q, $id) => $q->whereKeyNot($id)))
            ->with('session.station')->get()->keyBy('customer_id')->map(fn (SessionPlayer $p) => $p->session->station->name);
        $row = fn (Customer $c) => [
            'id' => $c->id, 'name' => $c->displayName(), 'phone' => $c->phone ? IndianMobile::display($c->phone) : '',
            'member' => $c->memberLabel($this->club()->id), 'on' => $playing->get($c->id),
        ];
        $picked = Customer::with('memberships')->findMany(array_filter($this->players))->keyBy('id');

        return [
            'places' => array_map(fn (?int $id) => match (true) {
                $id === null => null,
                $id === 0 => ['id' => 0, 'name' => 'Guest', 'phone' => '', 'member' => null, 'on' => null],
                default => $picked->has($id) ? $row($picked[$id]) : null,
            }, $this->players),
            'booker' => $this->startBookingId ? $this->booking($this->startBookingId)->customer_id : null,
            'members' => $this->membersFound()->map($row)->all(),
        ];
    }

    /** Members by name or number; with nothing typed, the latest few. */
    private function membersFound()
    {
        $search = trim($this->playerSearch);
        $digits = preg_match('/^[\d\s+\-()]+$/', $search) ? ltrim((string) preg_replace('/\D/', '', $search), '0') : '';

        return Customer::query()->with('memberships')->whereNotNull('phone')
            ->whereIn('id', Membership::where('club_id', $this->club()->id)->whereNull('ended_at')->select('customer_id'))
            ->whereNotIn('id', array_filter($this->players))
            ->when($digits !== '', fn ($q) => $q->where('phone', 'like', "%{$digits}%"))
            ->when($digits === '' && $search !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(6)->get();
    }

    private function clashData(): array
    {
        if (! $this->clash) {
            return ['clashBooking' => null];
        }

        return [
            'clashBooking' => Booking::with('customer')->find($this->clash['booking_id']),
            'clashAlternative' => $this->clash['alternative_id'] ? Station::find($this->clash['alternative_id']) : null,
        ];
    }

    /** "Amit’s booking": the counter doesn't show codes. */
    private static function bookingOf(Booking $booking): string
    {
        $name = $booking->customerName();

        return $name ? "{$name}’s booking" : 'the booking';
    }
}
