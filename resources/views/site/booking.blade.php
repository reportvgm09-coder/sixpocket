@php($d = $details)
<x-layouts.site :title="'Booking '.$d['code'].' · The Six Pocket'" robots="noindex, nofollow" class="page-booking">
    <div class="shell">
        <header class="top">
            <a class="brand" href="{{ url('/') }}" aria-label="The Six Pocket, home">
                <svg aria-hidden="true"><use href="#flag"/></svg>
                <span class="word"><small>The</small>Six Pocket</span>
            </a>
        </header>

        <main class="ticket-page">
            @if (session('status'))
                <p class="flash flash-ok" role="status">{{ session('status') }}</p>
            @endif
            @if (session('error'))
                <p class="flash flash-error" role="alert">{{ session('error') }}</p>
            @endif

            <p class="eyebrow">Your booking</p>
            <h1 class="code">{{ $d['code'] }}</h1>
            <p class="status status-{{ $d['status'] }}"><i></i>{{ $d['status_label'] }}</p>

            <dl class="ticket">
                <div><dt>Table</dt><dd>{{ $d['station'] }}@if ($d['players']) · {{ $d['players'] }}@endif</dd></div>
                <div><dt>Date</dt><dd>{{ $d['date'] }}</dd></div>
                <div><dt>Time</dt><dd>{{ $d['time'] }}</dd></div>
                <div><dt>Length</dt><dd>{{ $d['duration'] }}</dd></div>
                <div><dt>Price</dt><dd>{{ $d['price'] }} <span>· pay at the club</span></dd></div>
            </dl>

            @if ($d['status'] === 'booked')
                <p class="held">Your table is held for {{ $heldMinutes }} minutes after the start time.</p>
            @endif

            <div class="actions">
                <a class="btn btn-wa" href="https://wa.me/?text={{ rawurlencode($d['whatsapp_text']) }}" target="_blank" rel="noopener">
                    <svg aria-hidden="true"><use href="#i-wa"/></svg>Share on WhatsApp
                </a>
                @if ($d['maps_url'])
                    <a class="btn btn-ghost" href="{{ $d['maps_url'] }}" target="_blank" rel="noopener">
                        <svg aria-hidden="true"><use href="#i-pin"/></svg>Directions
                    </a>
                @endif
                <a class="btn btn-ghost" href="{{ $d['ics_url'] }}">
                    <svg aria-hidden="true"><use href="#i-cal"/></svg>Add to calendar
                </a>
            </div>

            @if ($canCancel)
                <form class="cancel" method="POST" action="{{ route('booking.cancel', $d['code']) }}" onsubmit="return confirm('Cancel this booking? The table goes back on sale.')">
                    @csrf
                    <input type="hidden" name="k" value="{{ $booking->access_token }}">
                    <button class="btn btn-quiet" type="submit">Cancel booking</button>
                </form>
            @endif

            <a class="again" href="{{ url('/') }}">Book another table <svg aria-hidden="true"><use href="#i-arrow"/></svg></a>
        </main>
    </div>
</x-layouts.site>
