@php
    $states = array_count_values(array_column($board['stations'], 'state'));
    $partial = ['bills' => 'open-bills', 'bookings' => 'bookings', 'booking' => 'booking-sheet'][$sheet] ?? $sheet.'-sheet';
    $grace = (int) config('sixpocket.booking.grace_minutes');
    $upcoming = count(array_filter($board['bookings'], fn ($b) => $b['status'] === 'booked'
        && \Illuminate\Support\Carbon::parse($b['starts_at'])->addMinutes($grace)->greaterThan($now)));
@endphp
<div class="ctr" wire:poll.5s x-data x-init="$store.clock.sync({{ $now->getTimestampMs() }})">
    <span hidden x-data="chime" data-latest="{{ $board['latest_online_id'] }}" data-text="{{ $board['latest_online_text'] }}"></span>
    <header class="ctr-top">
        <a class="brand" href="{{ route('counter') }}" aria-label="The Six Pocket counter">
            <svg aria-hidden="true"><use href="#flag"/></svg>
            <span class="word"><small>The</small>Six Pocket</span>
        </a>

        <div class="ctr-clock">
            <strong x-text="$store.clock.time()">{{ $now->format('g:i A') }}</strong>
            <span>{{ $now->format('D j M') }}</span>
        </div>

        <nav class="ctr-nav" aria-label="Counter">
            <button type="button" class="tb" wire:click="openBookings">
                <svg aria-hidden="true"><use href="#i-cal"/></svg><span>Bookings</span>
                <b class="count {{ $upcoming ? 'is-on' : '' }}" aria-label="{{ $upcoming }} still to arrive today">{{ $upcoming }}</b>
            </button>
            <button type="button" class="tb" wire:click="openCafeBill">
                <svg aria-hidden="true"><use href="#i-cup"/></svg><span>Café bill</span>
            </button>
            <button type="button" class="tb" wire:click="openBills">
                <svg aria-hidden="true"><use href="#i-receipt"/></svg><span>Open bills</span>
                <b class="count {{ $waiting ? 'is-on' : '' }}">{{ $waiting }}</b>
            </button>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="tb tb-quiet">Sign out</button>
            </form>
        </nav>
    </header>

    <p class="ctr-stats" aria-label="Floor right now">
        <span class="st st-in_use"><i></i>{{ $states['in_use'] ?? 0 }} playing</span>
        <span class="st st-free"><i></i>{{ $states['free'] ?? 0 }} free</span>
        @if ($states['booked'] ?? 0)
            <span class="st st-booked"><i></i>{{ $states['booked'] }} booked</span>
        @endif
        @if ($states['blocked'] ?? 0)
            <span class="st st-blocked"><i></i>{{ $states['blocked'] }} blocked</span>
        @endif
    </p>

    <main class="ctr-grid">
        @foreach ($board['stations'] as $s)
            @include('livewire.counter.card', ['s' => $s])
        @endforeach
    </main>

    @if ($sheet)
        <div class="scrim" wire:click="closeSheet" aria-hidden="true"></div>
        <aside class="sheet" role="dialog" aria-modal="true" aria-labelledby="sheet-title"
               wire:key="sheet-{{ $sheet }}-{{ $stationId }}-{{ $billId }}-{{ $bookingId }}"
               x-data x-on:keydown.escape.window="$wire.closeSheet()">
            @include('livewire.counter.'.$partial)
        </aside>
    @endif

    <div class="toasts" x-data="toasts" x-on:toast.window="push($event.detail)" aria-live="polite" wire:ignore>
        <template x-for="t in items" :key="t.id">
            <p class="toast" :class="'toast-' + t.kind">
                <svg aria-hidden="true"><use :href="t.kind === 'error' ? '#i-alert' : '#i-ok'"/></svg>
                <span x-text="t.text"></span>
            </p>
        </template>
    </div>
</div>
