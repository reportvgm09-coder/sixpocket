@use('App\Enums\Game')
@php
    $ps5 = $station->game === Game::Ps5;
    $teams = count($places) === 4;
    $full = ! in_array(null, $places, true);
@endphp
@include('livewire.counter.sheet-head', ['eyebrow' => $editingSessionId ? 'Change players' : 'Members match', 'heading' => $station->name])

<div class="sheet-body">
    <div class="sides">
        @foreach (array_chunk($places, $teams ? 2 : 1, true) as $side => $people)
            <div class="team-side">
                @if ($teams)
                    <h3>Team {{ $side ? 'B' : 'A' }}</h3>
                @endif
                @foreach ($people as $i => $p)
                    <button type="button" class="player {{ $p ? '' : 'is-empty' }}" aria-pressed="{{ $place === $i ? 'true' : 'false' }}" wire:click="pickPlace({{ $i }})" wire:key="place-{{ $i }}">
                        @if ($p)
                            <b>{{ $p['name'] }}</b> <x-member-tag :label="$p['member']"/>
                            <small>{{ $p['on'] ? "Playing on {$p['on']} now" : ($p['id'] === 0 ? 'Pays at the end' : ($p['id'] === $booker ? 'From the booking' : $p['phone'])) }}</small>
                        @else
                            <b>Player {{ $i + 1 }}</b><small>Pick below</small>
                        @endif
                    </button>
                @endforeach
            </div>
        @endforeach
    </div>

    <label class="field">
        <span>{{ $places[$place] ?? null ? 'Change player '.($place + 1) : 'Pick player '.($place + 1) }}</span>
        <input class="inp" type="search" wire:model.live.debounce.300ms="playerSearch" autocomplete="off" placeholder="Name or mobile number">
    </label>
    <div class="picks">
        <button type="button" class="pick" wire:click="chooseGuest"><b>Guest</b><small>Not a member</small></button>
        @forelse ($members as $m)
            <button type="button" class="pick" wire:click="choosePlayer({{ $m['id'] }})" wire:key="pick-{{ $m['id'] }}">
                <b>{{ $m['name'] }}</b> <x-member-tag :label="$m['member']"/>
                <small>{{ $m['on'] ? "Playing on {$m['on']} now" : $m['phone'] }}</small>
            </button>
        @empty
            <p class="muted-line">No member found. Add them as a guest, or make them a member under Customers.</p>
        @endforelse
    </div>

    @if ($ps5)
        <button type="button" class="btn btn-ghost btn-block" wire:click="{{ count($places) === 1 ? 'addOne' : 'backToOne' }}">{{ count($places) === 1 ? 'Add a second player' : 'Back to 1 player' }}</button>
    @else
        <button type="button" class="btn btn-ghost btn-block" wire:click="{{ $teams ? 'backToTwo' : 'addTwo' }}">{{ $teams ? 'Back to 2 players' : 'Add 2 more players' }}</button>
    @endif
</div>

<footer class="sheet-foot">
    @if ($clashBooking)
        @include('livewire.counter.clash')
    @else
        <button type="button" class="btn btn-go btn-lg {{ $full ? '' : 'is-waiting' }}" wire:click="startMembers" wire:loading.attr="disabled">
            <svg aria-hidden="true"><use href="#{{ $editingSessionId ? 'i-ok' : 'i-play' }}"/></svg>{{ $editingSessionId ? 'Save players' : 'Start '.$station->name }}
        </button>
    @endif
</footer>
