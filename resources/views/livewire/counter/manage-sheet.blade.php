@use('App\Enums\Game')
@use('App\Enums\PlayerMode')
@include('livewire.counter.sheet-head', ['eyebrow' => 'Playing since '.$session->started_at->format('g:i A'), 'heading' => $station->name])

<div class="sheet-body">
    <p class="big-timer" x-data x-text="$store.clock.since({{ $session->started_at->getTimestampMs() }})"></p>
    <p class="muted-line">{{ $session->match_kind === 'members' ? $session->playersLabel() : ($session->customer_name ?? 'Walk-in') }} · {{ $session->expected_end_at ? 'till '.$session->expected_end_at->format('g:i A') : 'open-ended' }}</p>

    @unless ($remote)
    <fieldset class="group">
        <legend>Playing till</legend>
        <div class="seg seg-wrap">
            <button type="button" class="seg-btn" aria-pressed="{{ $session->expected_end_at ? 'false' : 'true' }}" wire:click="setEnd('{{ $session->id }}')">Open</button>
            @foreach ([30 => 'In 30 min', 60 => 'In 1 h', 120 => 'In 2 h'] as $minutes => $text)
                <button type="button" class="seg-btn" wire:click="setEnd('{{ $session->id }}', {{ $minutes }})">{{ $text }}</button>
            @endforeach
        </div>
    </fieldset>
    @endunless

    <button type="button" class="btn btn-ghost btn-block" wire:click="editPlayers">{{ $session->match_kind === 'members' ? 'Change players' : 'Make it a members match' }}</button>

    @if (! $remote && $station->game === Game::Ps5 && $session->match_kind !== 'members')
        <fieldset class="group">
            <legend>Players <i>time from now is charged at the new rate</i></legend>
            <div class="seg">
                @foreach (PlayerMode::cases() as $case)
                    <button type="button" class="seg-btn" aria-pressed="{{ $mode === $case ? 'true' : 'false' }}" wire:click="switchPlayers('{{ $session->id }}', '{{ $case->value }}')">{{ $case->label() }}</button>
                @endforeach
            </div>
        </fieldset>
    @endif

    @unless ($remote)
    <fieldset class="group">
        <legend>Move to</legend>
        @if ($freeStations)
            <div class="seg seg-wrap">
                @foreach ($freeStations as $free)
                    <button type="button" class="seg-btn" wire:click="move('{{ $session->id }}', {{ $free['id'] }})" wire:confirm="Move this group to {{ $free['name'] }}?">{{ $free['name'] }}</button>
                @endforeach
            </div>
        @else
            <p class="muted-line">No station is free right now.</p>
        @endif
    </fieldset>
    @endunless
</div>

<footer class="sheet-foot sheet-foot-2">
    <button type="button" class="btn btn-ghost btn-lg" wire:click="openBill('{{ $session->bill_id }}')">
        <svg aria-hidden="true"><use href="#i-cup"/></svg>Café items
    </button>
    <button type="button" class="btn btn-stop btn-lg" wire:click="openBill('{{ $session->bill_id }}')">
        <svg aria-hidden="true"><use href="#i-stop"/></svg>Stop &amp; bill
    </button>
</footer>
