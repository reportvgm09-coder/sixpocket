<?php

use App\Console\Commands\SyncCommand;
use App\Counter\StartSession;
use App\Hub\CounterRequests;
use App\Hub\HubState;
use App\Hub\HubUnreachable;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\Club;
use App\Models\CounterRequest;
use App\Models\Hub;
use App\Models\Payment;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\InProcessTransport;

/** Loses the website's answer to chosen calls, after the website has done its part. */
class LosesAnswers extends InProcessTransport
{
    /** @var list<int> which sync calls, counted from now */
    public array $lose = [];

    /** @var list<array<string, mixed>> */
    public array $bodies = [];

    private int $calls = 0;

    public function loseNext(int ...$calls): void
    {
        [$this->calls, $this->lose, $this->bodies] = [0, $calls, []];
    }

    public function send(string $method, string $path, array $body = []): array
    {
        $answer = parent::send($method, $path, $body);
        if ($path === 'api/hub/sync') {
            $this->bodies[] = $body;
            if (in_array(++$this->calls, $this->lose, true)) {
                throw new HubUnreachable('Lost.');
            }
        }

        return $answer;
    }
}

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    $this->transport = new LosesAnswers;
    $this->staff = pairedPc($this->transport);
    $this->club = Club::current();
    syncPc();
});

function ask(string $name, array $input, ?User $by = null): CounterRequest
{
    return app(CounterRequests::class)->ask(test()->club, $by ?? test()->staff, $name, $input);
}

function askStart(string $station = 'Pool 2', array $more = []): CounterRequest
{
    return ask('start', ['station_id' => station($station)->id, 'match' => 'non_members', ...$more]);
}

/** A game on the PC, started from the website, whose hour has gone by. */
function playedAnHour(): PlaySession
{
    askStart();
    syncPc();
    Carbon::setTestNow(now()->addHour());
    syncPc();

    return PlaySession::sole();
}

it('is run by the PC and answered in one cycle, as the person who asked', function () {
    $request = askStart();
    expect($request->status)->toBe('waiting');

    syncPc();

    expect($request->fresh())->status->toBe('done')->result->toBe(['text' => 'Pool 2 started.'])
        ->and(Bill::sole()->opened_by)->toBe($this->staff->id)
        ->and(onHub(fn () => PlaySession::sole()->id))->toBe(PlaySession::sole()->id);
});

it('has the changed rows on the website before the answer', function () {
    askStart();
    $this->transport->loseNext();
    syncPc();

    $withAnswers = collect($this->transport->bodies)->filter(fn ($b) => $b['answers'] !== []);
    expect($withAnswers)->toHaveCount(1)->and($withAnswers->first()['pending'])->toBe(0);
});

it('names members by number, as the two sides count customers differently', function () {
    onHub(fn () => member('9800000010', 'Only here'));
    [$arjun, $rohan] = [member('9800000011', 'Arjun'), member('9800000012', 'Rohan')];
    syncPc();

    $request = ask('start', ['station_id' => station('Pool 2')->id, 'match' => 'members', 'players' => [$arjun->id, $rohan->id]]);
    syncPc();

    expect($request->fresh()->status)->toBe('done')->and(PlaySession::sole()->playersLabel())->toBe('Arjun v Rohan');
});

it('tells the website why the PC refused', function () {
    onHub(fn () => app(StartSession::class)->handle(station('Pool 2'), User::findOrFail($this->staff->id)));
    $request = askStart();
    syncPc();

    expect($request->fresh())->status->toBe('refused')->error->toContain('already playing')
        ->and(onHub(fn () => PlaySession::count()))->toBe(1);
});

it('carries a booking in the way back to the website', function () {
    $booking = bookingAt(station('Pool 2'), '2026-12-10 15:40');
    syncPc();
    $request = askStart(more: ['minutes' => 60]);
    syncPc();

    expect($request->fresh())->status->toBe('refused')
        ->result->toBe(['clash' => ['booking_id' => $booking->id, 'alternative_id' => station('Pool 1')->id]]);
});

it('refuses someone who no longer works there', function (Closure $leave) {
    $request = askStart();
    onHub($leave);
    syncPc();

    expect($request->fresh())->status->toBe('refused')->error->toBe('Your login doesn’t work at this club any more.')
        ->and(PlaySession::count())->toBe(0);
})->with([
    'switched off' => [fn () => DB::table('users')->where('id', test()->staff->id)->update(['active' => false])],
    'no role' => [fn () => DB::table('club_user')->where('user_id', test()->staff->id)->delete()],
]);

it('runs once when its answer is lost, and answers again', function () {
    $session = playedAnHour();
    ask('stop', ['session_id' => $session->id]);
    syncPc();
    $request = ask('pay', ['bill_id' => $session->bill_id, 'payments' => ['cash' => 18000], 'total' => 18000]);

    // 1 delivers it; 2 carries the rows and the answer.
    $this->transport->loseNext(2);
    expect(syncPc()->online)->toBeFalse()->and(onHub(fn () => Payment::count()))->toBe(1);

    Carbon::setTestNow(now()->addMinutes(3));
    $this->transport->loseNext();
    syncPc();
    expect($request->fresh()->status)->toBe('done')->and(onHub(fn () => Payment::count()))->toBe(1)
        ->and(collect($this->transport->bodies)->pluck('answers')->flatten(1)->pluck('id')->all())->toContain($request->id);
});

it('never runs later when it was lost on the way to the PC', function () {
    $request = askStart();
    $this->transport->loseNext(1);
    syncPc();
    expect($request->fresh()->status)->toBe('taken');

    Carbon::setTestNow(now()->addMinutes(2));
    syncPc();
    expect($request->fresh())->status->toBe('refused')->error->toContain('Nothing was done')
        ->and(onHub(fn () => PlaySession::count()))->toBe(0);
});

it('runs when it arrives on a second try in time', function () {
    $request = askStart();
    $this->transport->loseNext(1);
    syncPc();
    Carbon::setTestNow(now()->addSeconds(5));
    syncPc();

    expect($request->fresh()->status)->toBe('done');
});

it('expires when the PC never takes it', function () {
    $request = askStart();
    Carbon::setTestNow(now()->addSeconds(31));
    expect(app(CounterRequests::class)->check($request))->status->toBe('expired');

    syncPc();
    expect($request->fresh()->status)->toBe('expired')->and(onHub(fn () => PlaySession::count()))->toBe(0);
});

it('keeps waiting for the PC once it has taken it', function () {
    $request = askStart();
    $this->transport->loseNext(1);
    syncPc();
    Carbon::setTestNow(now()->addMinutes(5));

    expect(app(CounterRequests::class)->check($request->fresh())->isPending())->toBeTrue();
});

it('counts from when the button was pressed', function () {
    $pressed = now();
    askStart();
    Carbon::setTestNow(now()->addSeconds(20));
    syncPc();
    expect(PlaySession::sole()->started_at->equalTo($pressed))->toBeTrue();

    Carbon::setTestNow($pressed->copy()->addHour());
    ask('stop', ['session_id' => PlaySession::sole()->id]);
    Carbon::setTestNow(now()->addSeconds(20));
    syncPc();
    expect(PlaySession::sole()->ended_at->equalTo($pressed->copy()->addHour()))->toBeTrue();
});

it('goes by the PC’s own clock when the two differ', function () {
    $this->transport->websiteClockAhead = 90;
    $pcNow = now();
    onCloud(function () {
        Carbon::setTestNow(now()->addSeconds(90));
        askStart();
        Carbon::setTestNow(now()->subSeconds(90));
    });
    syncPc();

    expect(onHub(fn () => PlaySession::sole()->started_at->equalTo($pcNow)))->toBeTrue();
});

it('refuses a payment for a total that has changed, or that was not given', function (array $total, string $error) {
    $session = playedAnHour();
    ask('stop', ['session_id' => $session->id]);
    syncPc();
    $request = ask('pay', ['bill_id' => $session->bill_id, 'payments' => ['cash' => 18000]] + $total);
    syncPc();

    expect($request->fresh())->error->toBe($error)->and(Bill::sole()->status)->toBe(Bill::OPEN);
})->with([
    [['total' => 20000], 'The bill is now ₹180. Check it again.'],
    [[], 'The bill is now ₹180. Check it again.'],
]);

it('logs a skipped code as from the website', function () {
    $booking = bookingAt(station('Pool 2'), '2026-12-10 15:05');
    syncPc();
    askStart(more: ['booking_id' => $booking->id, 'code_skipped' => true]);
    syncPc();

    expect(Activity::where('action', 'booking.code_skipped')->sole())->user_id->toBe($this->staff->id)->data->toMatchArray(['from' => 'website']);
});

it('refuses what it does not know, and survives an error', function () {
    $unknown = ask('open_drawer', []);
    $missing = ask('stop', ['session_id' => 'nope']);
    $broken = ask('start', ['station_id' => station('Pool 1')->id, 'match' => 'non_members', 'until' => 'rubbish']);
    syncPc();

    expect($unknown->fresh())->status->toBe('refused')->error->toContain('Update it')
        ->and($missing->fresh())->status->toBe('refused')
        ->and($broken->fresh())->status->toBe('refused')->error->toContain('Do it at the counter')
        ->and(HubState::load())->not->toBeNull();
});

it('gives another club’s PC nothing', function () {
    $other = Club::factory()->create();
    $request = CounterRequest::create(['club_id' => $other->id, 'user_id' => $this->staff->id, 'name' => 'start', 'input' => [], 'status' => 'waiting']);
    syncPc();

    expect($request->fresh()->status)->toBe('waiting');
});

it('takes no answer for another club’s request', function () {
    $other = Club::factory()->create();
    $request = CounterRequest::create(['club_id' => $other->id, 'user_id' => $this->staff->id, 'name' => 'start', 'input' => [], 'status' => 'taken']);
    app(CounterRequests::class)->answered($this->club->hub, [['id' => $request->id, 'status' => 'done', 'error' => null, 'result' => []]]);

    expect($request->fresh()->status)->toBe('taken');
});

it('gives an older app nothing it can’t do', function () {
    config(['sixpocket.hub.app_version' => '1.0.0']);
    $request = askStart();
    syncPc();

    expect($request->fresh()->status)->toBe('waiting')->and(onHub(fn () => CounterRequest::count()))->toBe(0);
});

it('looks every second while someone has Tables open, else every 5', function () {
    syncPc();
    expect(onHub(fn () => HubState::load()->fast))->toBeFalse()->and(SyncCommand::secondsBetween(false))->toBe(5);

    app(CounterRequests::class)->watching($this->club);
    syncPc();
    expect(onHub(fn () => HubState::load()->fast))->toBeTrue()->and(SyncCommand::secondsBetween(true))->toBe(1);

    Carbon::setTestNow(now()->addMinute());
    syncPc();
    expect(onHub(fn () => HubState::load()->fast))->toBeFalse()->and(Hub::sole()->watched_until)->not->toBeNull();
});

it('forgets handled requests after a day, on both sides', function () {
    $done = askStart();
    syncPc();
    Carbon::setTestNow(now()->addHours(25));
    $new = askStart('Pool 1');
    $this->artisan('sixpocket:prune-requests')->assertSuccessful();
    onHub(fn () => Artisan::call('sixpocket:prune-requests'));

    expect(CounterRequest::pluck('id')->all())->toBe([$new->id])->and(onHub(fn () => CounterRequest::count()))->toBe(0)->and($done->fresh())->toBeNull();
});
