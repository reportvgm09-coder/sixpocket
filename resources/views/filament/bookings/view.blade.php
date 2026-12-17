@use('App\Support\Money')
@use('App\Models\Activity')
@use('App\Filament\Resources\Bookings\BookingResource')
<x-filament-panels::page>
    <div class="sp-grid">
        <x-filament::section>
            <x-slot name="heading">Booking</x-slot>
            <dl class="sp-dl">
                <dt>Status</dt><dd>{{ BookingResource::STATUSES[$booking->status] ?? $booking->status }}</dd>
                <dt>Table</dt><dd>{{ $booking->station?->name }}@if ($booking->mode) · {{ $booking->mode === 'double' ? '2 players' : '1 player' }}@endif</dd>
                <dt>When</dt><dd>{{ $booking->starts_at->format('D j M, g:i A') }} – {{ $booking->ends_at->format('g:i A') }}</dd>
                <dt>Quoted</dt><dd>{{ Money::format($booking->quoted_paise) }}</dd>
                <dt>Made</dt><dd>{{ BookingResource::SOURCES[$booking->source] ?? $booking->source }} · {{ $booking->created_at?->format('j M, g:i A') }}</dd>
                @if ($booking->checked_in_at)
                    <dt>Checked in</dt><dd>{{ $booking->checked_in_at->format('j M, g:i A') }}</dd>
                @endif
                @if ($booking->cancelled_at)
                    <dt>Cancelled</dt><dd>{{ $booking->cancelled_at->format('j M, g:i A') }}</dd>
                @endif
            </dl>
            @if ($booking->cancel_reason)
                <p class="sp-small" style="margin-top: 0.5rem;">Reason: {{ $booking->cancel_reason }}</p>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Customer</x-slot>
            <dl class="sp-dl">
                <dt>Name</dt><dd>{{ $booking->customer?->name }}</dd>
                <dt>Phone</dt><dd><a href="tel:{{ $booking->customer?->phone }}" style="text-decoration: underline;">{{ $booking->customer?->phone }}</a></dd>
            </dl>
        </x-filament::section>
    </div>

    <x-filament::section>
        <x-slot name="heading">History</x-slot>
        @forelse ($history as $entry)
            <p>
                <b>{{ Activity::actionLabel($entry->action) }}</b>
                <span class="sp-small">· {{ $entry->created_at->format('j M, g:i A') }} · {{ $entry->user?->name ?? 'Customer or system' }}</span>
                @if ($entry->data['reason'] ?? null)
                    <span class="sp-small">· {{ $entry->data['reason'] }}</span>
                @endif
            </p>
        @empty
            <p class="sp-small">Nothing logged yet.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
