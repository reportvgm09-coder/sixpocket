@use('App\Booking\BookingDetails')
@use('Illuminate\Support\Carbon')
@include('livewire.counter.sheet-head', ['eyebrow' => 'Bookings · '.$now->format('D j M'), 'heading' => "Today's bookings"])

<div class="sheet-body">
    @forelse ($board['bookings'] as $b)
        @php
            $at = Carbon::parse($b['starts_at']);
            $minutes = (int) round($at->diffInMinutes(Carbon::parse($b['ends_at'])));
        @endphp
        <button type="button" class="bk-row is-{{ $b['status'] }}" wire:click="openBooking('{{ $b['id'] }}')" wire:key="bk-{{ $b['id'] }}">
            <span class="bk-time">{{ $at->format('g:i') }}<small>{{ $at->format('A') }}</small></span>
            <span class="bk-main">
                <strong>{{ $b['station'] }}</strong>
                <span>{{ $b['customer'] ?? $b['code'] }} · {{ BookingDetails::duration($minutes) }}{{ $b['source'] === 'phone' ? ' · by phone' : '' }}</span>
            </span>
            @if ($b['member'])
                <span class="tag tag-member">Member</span>
            @endif
            @if ($b['clash'])
                <span class="flag">Double-booked</span>
            @endif
            @if ($b['station_off'])
                <span class="flag">Table off</span>
            @endif
            @if ($b['no_shows'] >= 2)
                <span class="flag">{{ $b['no_shows'] }} no-shows</span>
            @endif
            <span class="tag tag-{{ $b['status'] }}">{{ App\Counter\CounterBoard::STATUS[$b['status']] }}</span>
        </button>
    @empty
        <p class="empty">No bookings for today yet.</p>
    @endforelse
</div>

<footer class="sheet-foot">
    <button type="button" class="btn btn-ghost btn-lg btn-block" wire:click="openPhone">
        <svg aria-hidden="true"><use href="#i-phone"/></svg>New phone booking
    </button>
</footer>
