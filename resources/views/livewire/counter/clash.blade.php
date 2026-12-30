<div class="clash" role="alert">
    <p><svg aria-hidden="true"><use href="#i-alert"/></svg>{{ $clash['message'] }}</p>
    @if ($clashAlternative && ! $remote)
        <button type="button" class="btn btn-go btn-block" wire:click="moveClashAndStart" wire:loading.attr="disabled">
            Move {{ $clashBooking->customerName() ?? 'that' }}'s booking to {{ $clashAlternative->name }}
        </button>
    @endif
    @if ($clashBooking->starts_at->isFuture())
        <button type="button" class="btn btn-ghost btn-block" wire:click="startUntilClash" wire:loading.attr="disabled">
            Start until {{ $clashBooking->starts_at->format('g:i A') }}
        </button>
    @endif
    <button type="button" class="btn btn-ghost btn-block" wire:click="startAnyway" wire:loading.attr="disabled">Start anyway</button>
</div>
