<?php

namespace App\Counter;

use App\Enums\PlayerMode;
use App\Models\Bill;
use App\Models\PlaySession;
use App\Models\SessionPlayer;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Splits a non-members bill between Player 1 and Player 2: each pays for
 * their own café items and half of the rest, now.
 */
final class SplitByPlayer
{
    public function __construct(private ChooseWhoPays $whoPays) {}

    /**
     * @param  int  $shownTotal  the total staff saw, in paise
     * @return list<Bill>
     */
    public function handle(Bill $bill, int $shownTotal, User $by): array
    {
        return DB::transaction(function () use ($bill, $shownTotal, $by) {
            $bill = Locks::editableBill($bill);
            $session = self::session($bill) ?? throw new CounterException('This bill can’t be split by player.');
            $players = self::players($session)->each(fn (SessionPlayer $p) => $p->exists || $p->save());

            return $this->whoPays->handle(
                $bill, $players->map(fn (SessionPlayer $p) => new Payer($p->id, false))->all(), self::itemsOf($bill, $players), $shownTotal, $by,
            );
        });
    }

    /** @return ?list<int> what each would pay, in paise; null when it can't be split */
    public static function preview(Bill $bill): ?array
    {
        if (! $session = self::session($bill)) {
            return null;
        }
        $players = self::players($session);
        try {
            return ChooseWhoPays::preview($bill, $players, self::itemsOf($bill, $players));
        } catch (CounterException) {
            return null;
        }
    }

    /** The bill's game, when two non-members played it. */
    public static function session(Bill $bill): ?PlaySession
    {
        $session = $bill->sessions()->latest('id')->first();

        return $session && $session->match_kind !== PlaySession::MEMBERS
            && $session->segments()->get()->last()?->mode !== PlayerMode::Single ? $session : null;
    }

    /** @return Collection<int, SessionPlayer> both, those with no café item yet not saved */
    private static function players(PlaySession $session): Collection
    {
        $known = $session->players()->get()->keyBy('position');

        return collect([1, 2])->map(function (int $n) use ($known, $session) {
            if ($known->has($n)) {
                return $known[$n];
            }
            $player = new SessionPlayer(['club_id' => $session->club_id, 'play_session_id' => $session->id, 'position' => $n]);
            $player->id = $player->newUniqueId();

            return $player;
        });
    }

    /**
     * @param  Collection<int, SessionPlayer>  $players
     * @return array<string, string> café line => player
     */
    private static function itemsOf(Bill $bill, Collection $players): array
    {
        return $bill->lines()->whereIn('session_player_id', $players->pluck('id'))->pluck('session_player_id', 'id')->all();
    }
}
