@use('App\Booking\BookingDetails')
@use('App\Enums\Game')
@use('App\Enums\PlayerMode')
@use('App\Support\Money')
@php
    $tomorrow = $dates[0]->addDay()->toDateString();
@endphp
@include('livewire.counter.sheet-head', ['eyebrow' => 'Phone booking', 'heading' => 'Book for a caller'])

<div class="sheet-body">
    <fieldset class="group">
        <legend>Game</legend>
        <div class="seg">
            @foreach (Game::cases() as $g)
                <button type="button" class="seg-btn" aria-pressed="{{ $game === $g ? 'true' : 'false' }}" wire:click="$set('phoneGame', '{{ $g->value }}')">{{ $g->label() }}</button>
            @endforeach
        </div>
    </fieldset>

    <fieldset class="group">
        <legend>Table</legend>
        <div class="seg">
            <button type="button" class="seg-btn" aria-pressed="{{ $station ? 'false' : 'true' }}" wire:click="$set('phoneStation', 'any')">Any</button>
            @foreach ($stations as $st)
                <button type="button" class="seg-btn" aria-pressed="{{ $station?->id === $st->id ? 'true' : 'false' }}" wire:click="$set('phoneStation', '{{ $st->id }}')">{{ $st->name }}</button>
            @endforeach
        </div>
    </fieldset>

    @if ($game === Game::Ps5)
        <fieldset class="group">
            <legend>Players</legend>
            <div class="seg">
                @foreach (PlayerMode::cases() as $case)
                    <button type="button" class="seg-btn" aria-pressed="{{ $phoneMode === $case->value ? 'true' : 'false' }}" wire:click="$set('phoneMode', '{{ $case->value }}')">{{ $case->label() }}</button>
                @endforeach
            </div>
        </fieldset>
    @endif

    <fieldset class="group">
        <legend>Day</legend>
        <div class="seg seg-wrap">
            <button type="button" class="seg-btn" aria-pressed="{{ $phoneDate === $dates[0]->toDateString() ? 'true' : 'false' }}" wire:click="$set('phoneDate', '{{ $dates[0]->toDateString() }}')">Today</button>
            <button type="button" class="seg-btn" aria-pressed="{{ $phoneDate === $tomorrow ? 'true' : 'false' }}" wire:click="$set('phoneDate', '{{ $tomorrow }}')" @disabled($offline)>Tomorrow</button>
            <input class="inp inp-date" type="date" wire:model.live="phoneDate" min="{{ $dates[0]->toDateString() }}" max="{{ end($dates)->toDateString() }}" aria-label="Or pick a day" @disabled($offline)>
        </div>
        @if ($offline)
            <p class="muted-line">Later days need the internet</p>
        @endif
    </fieldset>

    <fieldset class="group">
        <legend>Start time <i>{{ count($times) }} free</i></legend>
        @if ($times)
            <div class="times">
                @foreach ($times as $t)
                    @php($value = $t['at']->format('Y-m-d H:i'))
                    <button type="button" class="seg-btn" aria-pressed="{{ $phoneTime === $value ? 'true' : 'false' }}" wire:click="$set('phoneTime', '{{ $value }}')" wire:key="t-{{ $value }}">{{ $t['at']->format('g:i A') }}</button>
                @endforeach
            </div>
        @else
            <p class="muted-line">No free times on this day. Try another day, or pick "Any".</p>
        @endif
    </fieldset>

    @if ($chosen)
        <fieldset class="group">
            <legend>Length</legend>
            <div class="seg seg-wrap">
                @foreach ($durations as $minutes)
                    <button type="button" class="seg-btn" aria-pressed="{{ (int) $phoneMinutes === $minutes ? 'true' : 'false' }}" wire:click="$set('phoneMinutes', {{ $minutes }})">{{ BookingDetails::duration($minutes) }}</button>
                @endforeach
            </div>
        </fieldset>
    @endif

    <label class="field">
        <span>Name</span>
        <input class="inp" wire:model="phoneName" autocomplete="off" maxlength="40" placeholder="Caller's name">
    </label>
    <label class="field">
        <span>Mobile</span>
        <input class="inp" wire:model="phoneNumber" inputmode="tel" autocomplete="off" maxlength="16" placeholder="98765 43210">
    </label>
    @if ($this->club()->messagesOn())
        <label class="check">
            <input type="checkbox" wire:model="phoneWhatsapp">
            <span>Send on WhatsApp</span>
        </label>
    @endif
</div>

<footer class="sheet-foot">
    <button type="button" class="btn btn-go btn-lg" wire:click="savePhoneBooking" wire:loading.attr="disabled" @disabled(! $chosen)>
        <svg aria-hidden="true"><use href="#i-phone"/></svg>
        @if ($chosen)
            Book {{ $chosen['at']->format('g:i A') }}
            @if ($rate && in_array((int) $phoneMinutes, $durations, true))
                <small>{{ Money::format((int) round($rate->paise_per_hour * (int) $phoneMinutes / 60)) }}</small>
            @endif
        @else
            Pick a start time
        @endif
    </button>
</footer>
