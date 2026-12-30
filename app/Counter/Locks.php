<?php

namespace App\Counter;

use App\Models\Bill;
use App\Models\Payment;
use App\Models\PlaySession;
use App\Models\Station;

/**
 * Row locks for counter actions, taken inside the action's transaction,
 * with the rules checked again once the lock is held. Two devices pressing
 * at once are served one after the other, and the second is refused.
 */
final class Locks
{
    /**
     * Locks a station that is about to take a session or a block.
     */
    public static function freeStation(Station $station): Station
    {
        $locked = Station::whereKey($station->id)->lockForUpdate()->firstOrFail();

        if (! $locked->active) {
            throw new CounterException("{$locked->name} is switched off.");
        }
        if ($locked->openSession()) {
            throw new CounterException("{$locked->name} is already playing.");
        }
        if ($block = $locked->activeBlock()) {
            throw new CounterException("{$locked->name} is blocked: ".rtrim($block->reason, '.').'.');
        }

        return $locked;
    }

    /**
     * Locks a session that must still be running.
     */
    public static function runningSession(PlaySession $session): PlaySession
    {
        $locked = PlaySession::whereKey($session->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isRunning()) {
            throw new CounterException('This session has already been stopped.');
        }

        return $locked;
    }

    /**
     * Locks a bill that must still be open.
     */
    public static function openBill(Bill $bill): Bill
    {
        $locked = Bill::whereKey($bill->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isOpen()) {
            throw new CounterException($locked->status === Bill::SPLIT ? 'This bill has already been split.' : self::alreadyPaid($locked));
        }

        return $locked;
    }

    /** "This bill has already been paid: Cash, taken by Asha." */
    private static function alreadyPaid(Bill $bill): string
    {
        $how = $bill->payments()->get()->map(fn (Payment $p) => Payment::METHODS[$p->method] ?? $p->method)->unique()->join(' + ');

        return 'This bill has already been paid'.($how && $bill->closer ? ": {$how}, taken by {$bill->closer->name}" : '').'.';
    }

    /**
     * Locks an open bill whose items or discount may still change: a share
     * of a split bill stays as it was shared.
     */
    public static function editableBill(Bill $bill): Bill
    {
        $locked = self::openBill($bill);

        if ($locked->split_from_id !== null) {
            throw new CounterException('This is a share of a split bill. Undo the split to change it.');
        }

        return $locked;
    }
}
