@use('App\Support\Money')
@use('App\Booking\BookingDetails')
@use('App\Enums\Game')
@use('App\Enums\PlayerMode')
@php($ps5 = $station->game === Game::Ps5)
@include('livewire.counter.sheet-head', ['eyebrow' => $station->name.' · '.Money::format($station->rateFor($ps5 ? PlayerMode::tryFrom($mode) : null)->paise_per_hour).'/h', 'heading' => 'Who’s playing?'])

<div class="sheet-body">
    @if ($startBooking)
        <p class="muted-line">{{ $startBooking->customerName() ? $startBooking->customerName().' booked ' : 'Booked for ' }}{{ BookingDetails::duration($startBooking->minutes()) }}, till {{ $startBooking->ends_at->format('g:i A') }}.</p>
    @else
        <fieldset class="group">
            <legend>Playing for</legend>
            <div class="seg seg-wrap">
                @foreach (['' => 'Open', '60' => '1 h', '90' => '1½ h', '120' => '2 h', '180' => '3 h'] as $minutes => $text)
                    <button type="button" class="seg-btn" aria-pressed="{{ (string) $expectedMinutes === (string) $minutes ? 'true' : 'false' }}" wire:click="$set('expectedMinutes', '{{ $minutes }}')">{{ $text }}</button>
                @endforeach
            </div>
        </fieldset>
    @endif

    @if ($ps5)
        <fieldset class="group">
            <legend>Players</legend>
            <div class="seg">
                @foreach (PlayerMode::cases() as $case)
                    <button type="button" class="seg-btn" aria-pressed="{{ $mode === $case->value ? 'true' : 'false' }}" wire:click="$set('mode', '{{ $case->value }}')">
                        {{ $case->label() }} <small>{{ Money::format($station->rateFor($case)->paise_per_hour) }}/h</small>
                    </button>
                @endforeach
            </div>
        </fieldset>
    @endif

    @if ($clashBooking)
        @include('livewire.counter.clash')
    @else
        <button type="button" class="kind" wire:click="membersMatch" wire:loading.attr="disabled">
            <b>Members match</b><span>{{ $ps5 ? 'Pick the players' : 'Pick the players and teams' }}</span>
        </button>
        <button type="button" class="kind" wire:click="startNonMembers" wire:loading.attr="disabled">
            <b>Non-members match</b><span>Starts {{ $station->name }} now</span>
        </button>
    @endif

    @unless ($startBooking)
        <button type="button" class="link" wire:click="askCode">I have a booking code</button>
    @endunless
</div>
