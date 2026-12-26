<?php

namespace App\Livewire\Concerns;

use App\Counter\CounterException;
use App\Hub\SecretBox;
use App\Lights\BoardAddress;
use App\Lights\WantedLights;
use App\Models\LightBoard;
use App\Models\LightChannel;
use App\Models\Station;
use App\Support\Mode;
use Illuminate\Support\Facades\Gate;

/**
 * The counter's lights and TVs, on the club PC only. Nothing here calls a
 * board: the lights process does, from what is saved.
 */
trait ManagesLights
{
    private const EMPTY_BOARD = ['id' => null, 'name' => '', 'address' => '', 'password' => ''];

    /** @var array{id: ?int, name: string, address: string, password: string} */
    public array $boardForm = self::EMPTY_BOARD;

    public function openLights(): void
    {
        if (Mode::isHub()) {
            $this->boardForm = self::EMPTY_BOARD;
            $this->open('lights');
        }
    }

    public function editBoard(int $id): void
    {
        if (! $this->maySetUpLights()) {
            return;
        }
        $board = LightBoard::findOrFail($id);
        $this->boardForm = ['id' => $board->id, 'name' => $board->name, 'address' => $board->address, 'password' => ''];
    }

    public function newBoard(): void
    {
        $this->boardForm = self::EMPTY_BOARD;
    }

    public function saveBoard(): void
    {
        if (! $this->maySetUpLights()) {
            return;
        }

        $this->attempt(function () {
            $id = $this->boardForm['id'] ?? null;
            $name = mb_substr(trim((string) ($this->boardForm['name'] ?? '')), 0, 40);
            $address = trim((string) ($this->boardForm['address'] ?? ''));
            $password = (string) ($this->boardForm['password'] ?? '');

            if ($name === '') {
                throw new CounterException('Give the board a name.');
            }
            if (! BoardAddress::valid($address)) {
                throw new CounterException("Use the board's address on the club's network, like 192.168.1.50.");
            }
            if ($other = LightBoard::where('address', $address)->whereKeyNot($id ?? 0)->first()) {
                throw new CounterException("{$other->name} already has that address.");
            }

            $board = $id ? LightBoard::findOrFail($id) : new LightBoard;
            $board->fill(['name' => $name, 'address' => $address]);
            if ($password !== '') {
                $board->password = app(SecretBox::class)->encrypt($password);
            }
            // Ask it afresh, at the next tick.
            $board->fill(['checked_at' => null, 'last_error' => null])->save();
            $board->channels()->update(['is_on' => null]);

            $this->boardForm = self::EMPTY_BOARD;
            $this->toast("{$name} saved.");
        });
    }

    public function removeBoard(int $id): void
    {
        if (! $this->maySetUpLights()) {
            return;
        }

        $this->attempt(function () use ($id) {
            $board = LightBoard::with('channels.station')->findOrFail($id);
            $board->channels->each($this->mustBeOff(...));
            $board->delete();
            $this->boardForm = self::EMPTY_BOARD;
            $this->toast("{$board->name} removed.");
        });
    }

    /**
     * @param  string  $value  "board id:relay", or "" for none
     */
    public function assignRelay(int $stationId, string $value): void
    {
        if (! $this->maySetUpLights()) {
            return;
        }

        $this->attempt(function () use ($stationId, $value) {
            $station = $this->station($stationId);
            $channel = $this->channelFor($station);
            [$boardId, $relay] = array_map('intval', explode(':', $value) + [0, 0]);
            if ($channel && $channel->light_board_id === $boardId && $channel->relay === $relay) {
                return;
            }
            if ($channel) {
                $this->mustBeOff($channel);
            }

            if ($value === '') {
                $channel?->delete();

                return;
            }
            if (! in_array($relay, LightBoard::RELAYS, true) || ! LightBoard::whereKey($boardId)->exists()) {
                throw new CounterException('Choose one of the relays listed.');
            }

            $taken = LightChannel::with('station')->where('light_board_id', $boardId)->where('relay', $relay)->first();
            if ($taken?->station) {
                throw new CounterException("Relay {$relay} is already used by {$taken->station->name}.");
            }
            $taken?->delete(); // its station is gone

            LightChannel::updateOrCreate(['station_id' => $station->id], [
                'light_board_id' => $boardId, 'relay' => $relay,
                'is_on' => null, 'hand_until' => null, 'test_until' => null,
            ]);
        });
    }

    public function testLight(int $stationId): void
    {
        if (! $this->maySetUpLights()) {
            return;
        }

        $this->attempt(function () use ($stationId) {
            $station = $this->station($stationId);
            $channel = $this->channelFor($station) ?? throw new CounterException("Choose a relay for {$station->name} first.");
            if ($channel->isPlayedOn()) {
                throw new CounterException("{$station->name} is being played on.");
            }
            $channel->update(['test_until' => now()->addSeconds((int) config('sixpocket.lights.test_seconds'))]);
            $this->toast("{$station->name} should come on for a moment.");
        });
    }

    private function lightsData(): array
    {
        return [
            'boards' => LightBoard::with('channels')->orderBy('id')->get(),
            'channels' => LightChannel::all()->keyBy('station_id'),
            'stations' => $this->club()->stations()->orderBy('sort')->orderBy('id')->get(),
        ];
    }

    /** False on the website; on the PC, anyone but the owner is refused. */
    private function maySetUpLights(): bool
    {
        if (! Mode::isHub()) {
            return false;
        }
        Gate::authorize('use-owner-pages');

        return true;
    }

    private function channelFor(Station $station): ?LightChannel
    {
        return LightChannel::where('station_id', $station->id)->first();
    }

    private function mustBeOff(LightChannel $channel): void
    {
        $name = $channel->station?->name;
        if ($channel->isPlayedOn()) {
            throw new CounterException("Stop {$name} first.");
        }
        if ($name && ($channel->is_on || WantedLights::isOn($channel, now()))) {
            throw new CounterException("Turn off {$name}'s light first.");
        }
    }
}
