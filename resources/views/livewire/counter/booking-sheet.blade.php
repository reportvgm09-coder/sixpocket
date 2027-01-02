@use('App\Booking\BookingDetails')
@use('App\Counter\CounterBoard')
@php
    $waiting = in_array($booking->status, ['booked', 'no_show'], true);
    $today = $waiting && App\Counter\CheckInBooking::isToday($booking, now());
@endphp
@include('livewire.counter.sheet-head', ['eyebrow' => 'Booking', 'heading' => $row['customer'] ?? $row['station']])

<div class="sheet-body">
    <dl class="facts">
        @if ($justBookedId === $booking->id)
            <div><dt>Code</dt><dd><strong>{{ $booking->code }}</strong><small class="facts-hint">Tell the caller: they give it when they come.</small></dd></div>
        @endif
        <div><dt>Table</dt><dd>{{ $row['station'] }}</dd></div>
        <div><dt>Time</dt><dd>{{ $booking->starts_at->format('D j M') }} · {{ BookingDetails::timeRange($booking->starts_at, $booking->ends_at) }} ({{ BookingDetails::duration($booking->minutes()) }})</dd></div>
        @if ($row['mode'])
            <div><dt>Players</dt><dd>{{ $row['mode'] === 'double' ? '2 players' : '1 player' }}</dd></div>
        @endif
        @if ($row['member'])
            <div><dt>Customer</dt><dd><x-member-tag :label="$row['member']"/></dd></div>
        @endif
        @if ($row['phone'])
            <div><dt>Mobile</dt><dd><a class="link" href="tel:{{ str_replace(' ', '', $row['phone']) }}">{{ $row['phone'] }}</a></dd></div>
        @endif
        <div><dt>Booked</dt><dd>{{ $row['source'] === 'phone' ? 'By phone' : 'Online' }} · {{ App\Support\Money::format($booking->quoted_paise) }}</dd></div>
        <div><dt>Status</dt><dd><span class="tag tag-{{ $row['status'] }}">{{ CounterBoard::STATUS[$row['status']] }}</span></dd></div>
        @if ($booking->cancel_reason)
            <div><dt>Why</dt><dd>{{ $booking->cancel_reason }}</dd></div>
        @endif
    </dl>

    @if ($row['clash'])
        <p class="flag flag-block"><svg aria-hidden="true"><use href="#i-alert"/></svg>Double-booked with {{ $row['clash'] }}</p>
    @endif

    @if ($row['station_off'])
        <p class="flag flag-block"><svg aria-hidden="true"><use href="#i-alert"/></svg>{{ $row['station'] }} is switched off. Move this booking to another table.</p>
    @endif

    @if ($row['no_shows'] >= 2)
        <p class="flag flag-block"><svg aria-hidden="true"><use href="#i-alert"/></svg>This number has missed {{ $row['no_shows'] }} bookings.</p>
    @endif

    @if ($booking->status === 'booked')
        <fieldset class="group">
            <legend>Move to another table</legend>
            @if ($moveTo->isNotEmpty())
                <div class="seg seg-wrap">
                    @foreach ($moveTo as $to)
                        <button type="button" class="seg-btn" wire:click="moveBooking({{ $to->id }})" wire:confirm="Move this booking to {{ $to->name }}?">Move to {{ $to->name }}</button>
                    @endforeach
                </div>
            @else
                <p class="muted-line">No other {{ $booking->station->game->label() }} table is free for this time.</p>
            @endif
        </fieldset>
    @endif

    @if ($waiting)
        <fieldset class="group">
            <legend>Cancel this booking</legend>
            <div class="seg seg-wrap">
                @foreach (['Customer called to cancel', 'Booked by mistake', 'Club closed early'] as $reason)
                    <button type="button" class="seg-btn" aria-pressed="{{ $cancelReason === $reason ? 'true' : 'false' }}" wire:click="$set('cancelReason', '{{ $reason }}')">{{ $reason }}</button>
                @endforeach
            </div>
            <input class="inp" wire:model="cancelReason" maxlength="120" placeholder="Or type why" aria-label="Why it's cancelled">
            <button type="button" class="btn btn-ghost btn-block" wire:click="cancelBooking" wire:loading.attr="disabled">Cancel booking</button>
        </fieldset>
    @endif
</div>

@if ($today)
    <footer class="sheet-foot {{ $booking->status === 'booked' && $booking->starts_at->isPast() ? 'sheet-foot-2' : '' }}">
        @if ($booking->status === 'booked')
            @if ($booking->starts_at->isPast())
                <button type="button" class="btn btn-ghost btn-lg" wire:click="noShow('{{ $booking->id }}')" wire:confirm="Mark {{ $row['customer'] ?? 'this booking' }} as a no-show?">No-show</button>
            @endif
            <button type="button" class="btn btn-go btn-lg" wire:click="startBooking('{{ $booking->id }}')" wire:loading.attr="disabled">
                <svg aria-hidden="true"><use href="#i-play"/></svg>Start {{ $row['station'] }}
            </button>
        @else
            <button type="button" class="btn btn-go btn-lg" wire:click="startBooking('{{ $booking->id }}')">
                <svg aria-hidden="true"><use href="#i-ok"/></svg>They've arrived
            </button>
        @endif
    </footer>
@endif
