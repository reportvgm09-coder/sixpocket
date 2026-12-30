@use('App\Booking\BookingDetails')
@include('livewire.counter.sheet-head', ['eyebrow' => 'Start', 'heading' => $station->name])

<form class="sheet-form" wire:submit="checkCode">
    <div class="sheet-body">
        @if ($startBooking)
            <p class="muted-line">Booked {{ BookingDetails::timeRange($startBooking->starts_at, $startBooking->ends_at) }}{{ $startBooking->customerName() ? ' · '.$startBooking->customerName() : '' }}</p>
        @endif
        <label class="field">
            <span>Ask for the booking code</span>
            <span class="codebox">SP-<input class="inp" wire:model="code" maxlength="8" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="_ _ _ _" x-data x-init="$nextTick(() => $el.focus())" aria-label="Booking code, 4 letters or numbers"></span>
        </label>
        <p class="muted-line">It’s on the customer’s booking page.</p>
    </div>
    <footer class="sheet-foot sheet-foot-2">
        @if ($startBooking)
            <button type="button" class="btn btn-ghost btn-lg" wire:click="skipCode" wire:loading.attr="disabled">Skip code</button>
        @else
            <button type="button" class="btn btn-ghost btn-lg" wire:click="openStart({{ $station->id }})">Back</button>
        @endif
        <button type="submit" class="btn btn-go btn-lg" wire:loading.attr="disabled">Continue</button>
    </footer>
</form>
