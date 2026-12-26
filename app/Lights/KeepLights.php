<?php

namespace App\Lights;

use App\Models\LightBoard;
use App\Models\LightChannel;
use App\Models\PlaySession;
use Carbon\CarbonInterface;

/**
 * Makes the relays match the floor: one tick compares what should be on with
 * what each board last reported and sends only the differences.
 */
final class KeepLights
{
    public function __construct(private RelayBoard $relays) {}

    public function tick(CarbonInterface $now): void
    {
        // A game takes over from a light put on by hand.
        LightChannel::whereNotNull('hand_until')
            ->whereIn('station_id', PlaySession::whereNull('ended_at')->select('station_id'))
            ->update(['hand_until' => null]);

        // Boards that answer go first, so a silent one can't hold them up.
        $boards = LightBoard::with('channels')->orderByRaw('last_error is not null')->orderBy('id')->get();
        foreach ($boards as $board) {
            if ($board->last_error !== null && ! $this->due($board, 'retry_seconds', $now)) {
                continue;
            }

            try {
                $this->bring($board, $now);
            } catch (BoardUnreachable $e) {
                $board->update(['checked_at' => $now, 'last_error' => $e->getMessage()]);
                $board->channels()->update(['is_on' => null]);
            }
        }
    }

    /** @throws BoardUnreachable */
    private function bring(LightBoard $board, CarbonInterface $now): void
    {
        if ($board->last_error !== null || $this->due($board, 'check_seconds', $now)
            || $board->channels->contains(fn (LightChannel $channel) => $channel->is_on === null)) {
            $states = $this->relays->read($board);
            foreach ($board->channels as $channel) {
                $this->reported($channel, $states[$channel->relay] ?? throw new BoardUnreachable("This board has no relay {$channel->relay}."));
            }
            $board->update(['checked_at' => $now, 'last_answered_at' => $now, 'last_error' => null]);
        }

        foreach ($board->channels as $channel) {
            $wanted = WantedLights::isOn($channel, $now);
            if ($channel->is_on !== $wanted) {
                $this->relays->set($board, $channel->relay, $wanted);
                $this->reported($channel, $wanted);
            }
        }
    }

    private function reported(LightChannel $channel, bool $on): void
    {
        $channel->is_on = $on;
        // The owner may have given the station another relay meanwhile.
        LightChannel::whereKey($channel->id)
            ->where('light_board_id', $channel->light_board_id)->where('relay', $channel->relay)
            ->where(fn ($q) => $q->whereNull('is_on')->orWhere('is_on', '!=', $on))
            ->update(['is_on' => $on]);
    }

    private function due(LightBoard $board, string $every, CarbonInterface $now): bool
    {
        return $board->checked_at === null
            || $board->checked_at->addSeconds((int) config("sixpocket.lights.{$every}"))->lessThanOrEqualTo($now);
    }
}
