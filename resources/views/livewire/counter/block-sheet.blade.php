@include('livewire.counter.sheet-head', ['eyebrow' => 'Block', 'heading' => $station->name])

<div class="sheet-body">
    <p class="muted-line">A blocked station can't be started here, and won't be offered online.</p>

    <fieldset class="group">
        <legend>Why</legend>
        <div class="seg seg-wrap">
            @foreach (['Repair', 'Cleaning', 'Private event', 'Staff use'] as $reason)
                <button type="button" class="seg-btn" aria-pressed="{{ $blockReason === $reason ? 'true' : 'false' }}" wire:click="$set('blockReason', '{{ $reason }}')">{{ $reason }}</button>
            @endforeach
        </div>
        <input class="inp" wire:model="blockReason" maxlength="80" placeholder="Or type a reason" aria-label="Reason">
    </fieldset>

    <fieldset class="group">
        <legend>For how long</legend>
        <div class="seg seg-wrap">
            @foreach (['' => 'Until I unblock', '30' => '30 min', '60' => '1 h', '120' => '2 h', '240' => '4 h'] as $minutes => $text)
                <button type="button" class="seg-btn" aria-pressed="{{ (string) $blockMinutes === (string) $minutes ? 'true' : 'false' }}" wire:click="$set('blockMinutes', '{{ $minutes }}')">{{ $text }}</button>
            @endforeach
        </div>
    </fieldset>
</div>

<footer class="sheet-foot">
    <button type="button" class="btn btn-ghost btn-lg btn-block" wire:click="block" wire:loading.attr="disabled">
        <svg aria-hidden="true"><use href="#i-lock"/></svg>Block {{ $station->name }}
    </button>
</footer>
