<?php

namespace App\Counter;

use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Models\Activity;
use App\Models\BillLine;
use App\Models\Customer;
use App\Models\PlaySession;
use App\Models\SessionPlayer;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Says who plays a members match: 2 players, or 4 as teams A and B (the
 * first two against the last two); 1 or 2 on a PS5, whose price follows.
 */
final class MatchPlayers
{
    public function __construct(private SwitchPlayers $switch) {}

    /**
     * @param  list<?int>  $customerIds  null is a guest; replaces the players there were
     */
    public function set(PlaySession $session, array $customerIds, User $by): void
    {
        DB::transaction(function () use ($session, $customerIds, $by) {
            $session = Locks::runningSession($session);
            $segment = $session->currentSegment();
            $ps5 = $segment->station->game === Game::Ps5;
            self::check($session->club_id, $customerIds, $ps5);

            if ($ps5 && $segment->mode !== ($mode = count($customerIds) === 2 ? PlayerMode::Double : PlayerMode::Single)) {
                $this->switch->handle($session, $mode, $by);
            }

            // One by one, so each change is sent to the website.
            $before = $session->players()->get()->each->delete();
            $after = collect();
            foreach ($customerIds as $i => $customerId) {
                $after[] = SessionPlayer::create([
                    'club_id' => $session->club_id, 'play_session_id' => $session->id, 'position' => $i + 1,
                    'team' => count($customerIds) === 4 ? ($i < 2 ? 'A' : 'B') : null, 'customer_id' => $customerId,
                ]);
            }
            self::carryItems($session, $before, $after);
            $session->update(['match_kind' => PlaySession::MEMBERS]);

            Activity::record('session.players', $session, $by, [
                'station' => $segment->station->name, 'players' => $session->fresh()->playersLabel(),
            ]);
        });
    }

    /**
     * Café items stay with the player who had them: the same member, or the
     * guest in the same place. What someone who left had is shared.
     *
     * @param  Collection<int, SessionPlayer>  $before
     * @param  Collection<int, SessionPlayer>  $after
     */
    private static function carryItems(PlaySession $session, Collection $before, Collection $after): void
    {
        BillLine::where('bill_id', $session->bill_id)->whereIn('session_player_id', $before->pluck('id'))->get()
            ->each(function (BillLine $line) use ($before, $after) {
                $old = $before->firstWhere('id', $line->session_player_id);
                $same = $after->first(fn (SessionPlayer $p) => $p->customer_id === $old->customer_id
                    && ($old->customer_id !== null || $p->position === $old->position));
                $line->update(['session_player_id' => $same?->id]);
            });
    }

    /** @param  list<?int>  $customerIds */
    public static function check(int $clubId, array $customerIds, bool $ps5): void
    {
        if ($ps5 && ! in_array(count($customerIds), [1, 2], true)) {
            throw new CounterException('A PS5 takes 1 or 2 players.');
        }
        if (! $ps5 && ! in_array(count($customerIds), [2, 4], true)) {
            throw new CounterException('Pick 2 players, or 4 for teams.');
        }

        $members = array_values(array_filter($customerIds, fn (?int $id) => $id !== null));
        if ($members === []) {
            throw new CounterException('At least one player must be a member.');
        }
        foreach (array_count_values($members) as $id => $times) {
            $customer = Customer::findOrFail($id);
            if ($times > 1) {
                throw new CounterException("{$customer->displayName()} is picked twice.");
            }
            if (! $customer->isMember($clubId)) {
                throw new CounterException("{$customer->displayName()} isn’t a member.");
            }
        }
    }
}
