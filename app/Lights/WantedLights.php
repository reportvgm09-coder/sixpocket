<?php

namespace App\Lights;

use App\Models\LightChannel;
use Carbon\CarbonInterface;

/**
 * Whether a light should be on: while its station is played on, or while
 * someone has put it on by hand or is testing it.
 */
final class WantedLights
{
    public static function isOn(LightChannel $channel, CarbonInterface $now): bool
    {
        return $channel->hand_until?->greaterThan($now)
            || $channel->test_until?->greaterThan($now)
            || $channel->isPlayedOn();
    }
}
