<?php

namespace App\Hub;

use App\Models\Booking;
use App\Models\CounterRequest;
use App\Models\OutboxEntry;
use App\Sync\BookingMerge;
use App\Sync\SyncRecorder;
use App\Sync\SyncRow;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * One check-in with the website: send everything waiting, oldest first, then
 * take what changed there. The counter never waits for this.
 */
final class SyncCycle
{
    /** A runaway guard: no cycle sends more batches than this. */
    private const MAX_BATCHES = 1000;

    public function __construct(private HubTransport $transport, private FullRefresh $refresh, private RunRequests $requests) {}

    public function run(CarbonInterface $now): SyncResult
    {
        $now = CarbonImmutable::instance($now);
        $state = HubState::load();
        if (! $state->isPaired() || $state->replaced) {
            return new SyncResult;
        }

        $wasOffline = ! $state->isOnline($now);
        $pushed = $pulled = $newOnline = 0;

        try {
            $batches = 0;
            do {
                $batch = OutboxEntry::orderBy('id')->limit((int) config('sixpocket.hub.batch'))->get();
                $pending = OutboxEntry::count() - $batch->count();
                // Answers go with the last rows, so the website has those first.
                $answers = $pending === 0 ? $this->requests->unsent() : collect();

                $answer = $this->transport->send('POST', 'api/hub/sync', [
                    'outbox' => $batch->map(fn (OutboxEntry $e) => $e->only(['id', 'table_name', 'row_id', 'op', 'row']))->all(),
                    'cursor' => $state->cursor,
                    'pending' => $pending,
                    'answers' => $answers->map(fn (CounterRequest $r) => $r->only(['id', 'status', 'error', 'result']))->all(),
                    'app_version' => (string) config('sixpocket.hub.app_version'),
                    'clock' => $now->format('Y-m-d H:i:s'),
                ]);

                [$sent, $taken, $new] = $this->take($state, $answer, $pending, $now);
                $pushed += $sent;
                $pulled += $taken;
                $newOnline += $new;
                CounterRequest::whereKey($answers->pluck('id'))->update(['sent_at' => $now]);
                $this->requests->handle($answer['requests'] ?? []);
            } while ((OutboxEntry::exists() || $this->requests->unsent()->isNotEmpty()) && ++$batches < self::MAX_BATCHES);

            if ($wasOffline && $state->lastContactAt !== null) {
                $state->backOnlineAt = $now;
                $state->backOnlineBookings = $newOnline;
            }
            $state->lastContactAt = $now;
            $state->save();

            if ($state->refreshedAt === null || $state->refreshedAt->lte($now->subMinutes((int) config('sixpocket.hub.full_refresh_minutes')))) {
                $this->refresh->run($now);
            }
        } catch (HubUnreachable) {
            return new SyncResult($pushed, $pulled, $newOnline, online: false);
        } catch (HubRefused $e) {
            $this->refused($e, $now);
        }

        return new SyncResult($pushed, $pulled, $newOnline, online: true);
    }

    /**
     * Store one answer: drop what the website applied, take new codes and
     * changes, and note the contact.
     *
     * @param  array<string, mixed>  $answer
     * @return array{0: int, 1: int, 2: int} sent, taken, new online bookings
     */
    private function take(HubState $state, array $answer, int $pending, CarbonImmutable $now): array
    {
        return DB::transaction(function () use ($state, $answer, $pending, $now) {
            $sent = 0;
            if (($answer['applied_up_to'] ?? null) !== null) {
                $sent = OutboxEntry::where('id', '<=', $answer['applied_up_to'])->delete();
            }

            foreach ($answer['recoded'] ?? [] as $recode) {
                DB::table('bookings')->where('id', $recode['id'])->update(['code' => $recode['code']]);
            }

            $new = 0;
            $changes = $answer['changes'] ?? [];
            usort($changes, fn ($a, $b) => $a['seq'] <=> $b['seq']);
            foreach ($changes as $change) {
                if ($change['op'] === 'delete') {
                    SyncRow::delete($change['table'], $change['row_id']);

                    continue;
                }

                $isNew = $change['table'] === 'bookings' && ! DB::table('bookings')->where('id', $change['row_id'])->exists();
                $stored = SyncRow::apply($change['table'], $change['row'], false);

                if ($change['table'] === 'bookings') {
                    if ($isNew && ($change['row']['source'] ?? null) === Booking::ONLINE) {
                        $new++;
                    }
                    if (BookingMerge::differs($stored, $change['row'])) {
                        SyncRecorder::resend(Booking::findOrFail($change['row_id']));
                    }
                }
            }

            $state->cursor = (int) $answer['cursor'];
            $state->lastContactAt = $now;
            $state->clockOffsetSeconds = CarbonImmutable::parse($answer['server_time'])->getTimestamp() - $now->getTimestamp();
            $state->stopped = null;
            $state->updateNeeded = false;
            $state->fast = (bool) ($answer['fast'] ?? false);
            if ($pending === 0) {
                $state->caughtUpAt = $now;
            }
            $state->save();

            return [$sent, count($changes), $new];
        });
    }

    private function refused(HubRefused $e, CarbonImmutable $now): void
    {
        $state = HubState::load();
        $state->lastContactAt = $now;

        if ($e->status === 401) {
            // Another PC was paired, or the website no longer knows this one.
            $state->replaced = true;
        } elseif ($e->status === 426) {
            $state->updateNeeded = true;
        } else {
            $state->stopped = $e->getMessage();
            Log::error('Sync stopped: the website refused an entry', ['status' => $e->status, 'error' => $e->error, 'message' => $e->getMessage()]);
        }

        $state->save();
    }
}
