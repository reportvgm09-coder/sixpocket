{{-- Upcoming bookings on the table being edited (admin design, 9.4). --}}
<div style="border:1px solid rgba(250,2,107,.35);border-radius:.6rem;padding:.75rem .9rem;font-size:.9rem">
    <p style="margin:0 0 .4rem;font-weight:600">Upcoming bookings on this table</p>
    <ul style="margin:0;padding:0;list-style:none;display:grid;gap:.2rem">
        @foreach ($bookings as $booking)
            <li>{{ $booking->starts_at->format('D j M, g:i A') }} · {{ $booking->customer?->name ?? 'Customer' }} · {{ $booking->code }}</li>
        @endforeach
    </ul>
    <p style="margin:.5rem 0 0;opacity:.7">Switching the table off keeps these bookings. The counter flags them so staff can move them.</p>
</div>
