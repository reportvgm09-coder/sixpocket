<?php

namespace App\Billing;

/**
 * Per-minute charges for a session's parts. Prices include GST.
 */
final class TimeCharge
{
    /**
     * Each part's minutes are the rounded minute marks of its end and start,
     * counted from the session start, so the parts always add up to the
     * session rounded to the nearest minute. Any shortfall below the minimum
     * is charged on the last part. Each line is rounded to the rupee.
     *
     * @param  list<Segment>  $segments  in time order
     * @return list<array{label: string, minutes: int, amount_paise: int}>
     */
    public static function lines(array $segments, int $minimumMinutes = 30): array
    {
        if ($segments === []) {
            return [];
        }

        $sessionStart = $segments[0]->start;
        $mark = fn ($time) => (int) round($sessionStart->diffInSeconds($time) / 60);

        $lines = [];
        foreach ($segments as $segment) {
            $lines[] = [
                'label' => $segment->label,
                'minutes' => $mark($segment->end) - $mark($segment->start),
                'rate' => $segment->ratePaisePerHour,
            ];
        }

        $shortfall = $minimumMinutes - array_sum(array_column($lines, 'minutes'));
        if ($shortfall > 0) {
            $lines[array_key_last($lines)]['minutes'] += $shortfall;
        }

        return array_map(fn (array $line) => [
            'label' => $line['label'],
            'minutes' => $line['minutes'],
            'amount_paise' => (int) round($line['minutes'] * $line['rate'] / 60 / 100) * 100,
        ], $lines);
    }
}
