<?php

use App\Sync\BookingMerge;

$row = fn (array $o = []) => array_merge(['id' => 'b1', 'status' => 'booked', 'station_id' => 1,
    'starts_at' => '2026-12-10 19:00:00', 'ends_at' => '2026-12-10 20:00:00', 'checked_in_at' => null,
    'cancelled_at' => null, 'cancel_reason' => null, 'cancelled_by' => null, 'play_session_id' => null], $o);

it('lets a check-in at the counter beat a customer cancel, from either side', function () use ($row) {
    $pc = $row(['status' => 'checked_in', 'checked_in_at' => '2026-12-10 19:02:00', 'play_session_id' => 's1']);
    $web = $row(['status' => 'cancelled', 'cancelled_at' => '2026-12-10 19:01:00', 'cancel_reason' => 'Plans changed']);

    expect(BookingMerge::merge($web, $pc, true))->toMatchArray(['status' => 'checked_in', 'play_session_id' => 's1', 'cancelled_at' => null, 'cancel_reason' => null])
        ->and(BookingMerge::merge($pc, $web, false))->toMatchArray(['status' => 'checked_in', 'play_session_id' => 's1', 'cancelled_at' => null, 'cancel_reason' => null]);
});

it('lets a customer cancel beat a no-show', function () use ($row) {
    expect(BookingMerge::merge($row(['status' => 'no_show']), $row(['status' => 'cancelled', 'cancelled_at' => '2026-12-10 18:50:00']), false))
        ->toMatchArray(['status' => 'cancelled', 'cancelled_at' => '2026-12-10 18:50:00']);
});

it('never lets a status go back down', function () use ($row) {
    $done = $row(['status' => 'completed', 'checked_in_at' => '2026-12-10 19:02:00', 'play_session_id' => 's1']);

    expect(BookingMerge::merge($done, $row(), false))->toMatchArray(['status' => 'completed', 'play_session_id' => 's1'])
        ->and(BookingMerge::merge($done, $row(['status' => 'checked_in', 'checked_in_at' => '2026-12-10 19:02:00', 'play_session_id' => 's1']), true)['status'])->toBe('completed');
});

it('keeps the table and times the PC has', function () use ($row) {
    $pc = $row(['station_id' => 2, 'starts_at' => '2026-12-10 19:30:00', 'ends_at' => '2026-12-10 20:30:00']);

    expect(BookingMerge::merge($row(), $pc, true))->toMatchArray(['station_id' => 2, 'starts_at' => '2026-12-10 19:30:00', 'ends_at' => '2026-12-10 20:30:00'])
        ->and(BookingMerge::merge($pc, $row(), false))->toMatchArray(['station_id' => 2, 'starts_at' => '2026-12-10 19:30:00', 'ends_at' => '2026-12-10 20:30:00']);
});

it('keeps every other column as it was set at creation', function () use ($row) {
    $local = $row(['code' => 'SP-AAAA', 'quoted_paise' => 18000]);

    expect(BookingMerge::merge($local, $row(['code' => 'SP-BBBB', 'quoted_paise' => 1]), true))
        ->toMatchArray(['code' => 'SP-AAAA', 'quoted_paise' => 18000]);
});

it('takes a new booking as it arrives', function () use ($row) {
    expect(BookingMerge::merge(null, $row(), false))->toBe($row());
});
