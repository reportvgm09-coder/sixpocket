@use('App\Support\Money')
@use('App\Enums\Game')
@use('App\Enums\PlayerMode')
@php($ps5 = $station->game === Game::Ps5)
@include('livewire.counter.sheet-head', ['eyebrow' => 'Start', 'heading' => $station->name])

<div class="sheet-body">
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

    <fieldset class="group">
        <legend>Playing for</legend>
        <div class="seg seg-wrap">
            @foreach (['' => 'Open', '60' => '1 h', '90' => '1½ h', '120' => '2 h', '180' => '3 h'] as $minutes => $text)
                <button type="button" class="seg-btn" aria-pressed="{{ (string) $expectedMinutes === (string) $minutes ? 'true' : 'false' }}" wire:click="$set('expectedMinutes', '{{ $minutes }}')">{{ $text }}</button>
            @endforeach
        </div>
    </fieldset>

    <label class="field">
        <span>Name <i>optional</i></span>
        <input class="inp" wire:model="customerName" autocomplete="off" maxlength="60" placeholder="Walk-in">
    </label>
</div>

<footer class="sheet-foot">
    <button type="button" class="btn btn-go btn-lg" wire:click="start" wire:loading.attr="disabled">
        <svg aria-hidden="true"><use href="#i-play"/></svg>
        Start {{ $station->name }}
        <small>{{ Money::format($station->rateFor($ps5 ? PlayerMode::tryFrom($mode) : null)->paise_per_hour) }}/h</small>
    </button>
</footer>
