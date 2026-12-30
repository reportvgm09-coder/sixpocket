<?php

use App\Counter\ChooseWhoPays;
use App\Counter\MatchStart;
use App\Counter\Payer;
use App\Counter\StartMatch;
use App\Counter\StopSession;
use App\Counter\UndoSplit;
use App\Credit\Balance;
use App\Models\Bill;
use App\Models\Club;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    $this->staff = pairedPc(new InProcessTransport);
    syncPc();
});

it('takes a split, an undo and the shares to the website', function () {
    $split = fn (bool $onAccount) => onHub(function () use ($onAccount) {
        $bill = Bill::whereNull('split_from_id')->sole();
        [$a, $b] = $bill->sessions()->first()->players->all();
        app(ChooseWhoPays::class)->handle($bill, [new Payer($a->id, $onAccount), new Payer($b->id, false)], [], 18000, User::findOrFail($this->staff->id));
    });
    onHub(function () {
        $staff = User::findOrFail($this->staff->id);
        $session = app(StartMatch::class)->handle(station('Pool 2'), $staff, new MatchStart(match: 'members', players: [member('9800000011', 'Arjun')->id, null]));
        Carbon::setTestNow(now()->addHour());
        app(StopSession::class)->handle($session, $staff);
    });

    $split(false);
    syncPc();
    expect(onCloud(fn () => Bill::where('status', Bill::OPEN)->whereNotNull('split_from_id')->count()))->toBe(2);

    onHub(fn () => app(UndoSplit::class)->handle(Bill::whereNull('split_from_id')->sole(), User::findOrFail($this->staff->id)));
    syncPc();
    expect(onCloud(fn () => Bill::sole()->status))->toBe(Bill::OPEN);

    $split(true);
    expect(syncPc()->online)->toBeTrue()
        ->and(onCloud(fn () => Bill::orderBy('id')->pluck('status')->all()))->toBe([Bill::SPLIT, Bill::PAID, Bill::OPEN])
        ->and(onCloud(fn () => Balance::of(Club::current(), Customer::where('name', 'Arjun')->sole())))->toBe(9000);
});
