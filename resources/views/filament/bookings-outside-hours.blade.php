{{-- Upcoming bookings the new hours leave outside (admin design, 9.5). --}}
<x-filament::section heading="Bookings outside the new hours" icon="heroicon-o-phone" icon-color="warning">
    <p style="margin:0 0 .5rem;opacity:.8">These stay booked. Call the customers to move or cancel them.</p>
    <ul style="margin:0;padding:0;list-style:none;display:grid;gap:.3rem">
        @foreach ($bookings as $booking)
            <li>
                {{ $booking->starts_at->format('D j M, g:i A') }} · {{ $booking->station->name }} ·
                {{ $booking->customer?->name ?? 'Customer' }}
                @if ($booking->customer?->phone)
                    · <a href="tel:{{ $booking->customer->phone }}" style="text-decoration:underline">{{ \App\Support\IndianMobile::display($booking->customer->phone) }}</a>
                @endif
                · {{ $booking->code }}
            </li>
        @endforeach
    </ul>
</x-filament::section>
