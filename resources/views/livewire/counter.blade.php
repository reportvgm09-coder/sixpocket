@php
    $states = array_count_values(array_column($board['stations'], 'state'));
    $partial = ['bills' => 'open-bills', 'bookings' => 'bookings', 'booking' => 'booking-sheet'][$sheet] ?? $sheet.'-sheet';
    $grace = (int) config('sixpocket.booking.grace_minutes');
    $upcoming = count(array_filter($board['bookings'], fn ($b) => $b['status'] === 'booked'
        && \Illuminate\Support\Carbon::parse($b['starts_at'])->addMinutes($grace)->greaterThan($now)));
@endphp
<div class="ctr" wire:poll.{{ $requestId ? '1s' : '5s' }} x-data x-init="$store.clock.sync({{ $now->getTimestampMs() }})">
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

        @if ($hub)
            <span class="ctr-link {{ $hub['online'] ? 'is-on' : 'is-off' }}" role="status">
                <i aria-hidden="true"></i>{{ $hub['online'] ? 'Online' : 'Offline' }}
            </span>
        @endif

        <nav class="ctr-nav" aria-label="Counter">
            @unless ($remote)
            <button type="button" class="tb" wire:click="openBookings">
                <svg aria-hidden="true"><use href="#i-cal"/></svg><span>Bookings</span>
                <b class="count {{ $upcoming ? 'is-on' : '' }}" aria-label="{{ $upcoming }} still to arrive today">{{ $upcoming }}</b>
            </button>
            <button type="button" class="tb" wire:click="openCafeBill">
                <svg aria-hidden="true"><use href="#i-cup"/></svg><span>Café bill</span>
            </button>
            @endunless
            <button type="button" class="tb" wire:click="openBills">
                <svg aria-hidden="true"><use href="#i-receipt"/></svg><span>Open bills</span>
                <b class="count {{ $waiting ? 'is-on' : '' }}">{{ $waiting }}</b>
            </button>
            @unless ($remote)
            <button type="button" class="tb" wire:click="openCustomers">
                <svg aria-hidden="true"><use href="#i-user"/></svg><span>Customers</span>
            </button>
            <button type="button" class="tb" wire:click="openCash">
                <svg aria-hidden="true"><use href="#i-cash"/></svg><span>Cash</span>
            </button>
            @endunless
            @if ($remote && $owner)
                <a class="tb tb-quiet" href="{{ \App\Filament\Pages\Home::getUrl() }}">Owner pages</a>
            @endif
            @if ($hub)
                <button type="button" class="tb" wire:click="openPrinters">
                    <svg aria-hidden="true"><use href="#i-print"/></svg><span>Printers</span>
                </button>
                <button type="button" class="tb" wire:click="openLights">
                    <svg aria-hidden="true"><use href="#i-bulb"/></svg><span>Lights</span>
                </button>
            @endif
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="tb tb-quiet">Sign out</button>
            </form>
            @if ($hub && $owner)
                <button type="button" class="tb tb-quiet" data-quit>Close app</button>
            @endif
        </nav>
    </header>

    @if ($hub)
        @foreach (array_filter([
            'warn' => $hub['banner'],
            'clock' => $hub['clock'],
            'stop' => $hub['stopped'],
            'update' => $hub['update_needed'] ? 'Update needed. Install the new counter app so the website can take this PC’s changes. The counter still works.' : null,
        ]) as $kind => $text)
            <p class="ctr-banner ctr-banner-{{ $kind }}" role="alert">{{ $text }}</p>
        @endforeach
    @endif

    @if ($cannotAsk)
        <p class="ctr-banner ctr-banner-warn" role="alert">{{ $cannotAsk }}</p>
    @endif
    @if ($requestId)
        <p class="asking" role="status"><i aria-hidden="true"></i>Asking the club PC…</p>
    @endif

    @foreach ($failedSlips as $slip)
        <div class="ctr-banner ctr-banner-warn slip-failed" role="alert" wire:key="slip-{{ $slip->id }}">
            <span>Kitchen slip {{ $slip->number }} didn't print<small>{{ $slip->place }}</small></span>
            <button type="button" class="btn btn-go btn-sm" wire:click="retrySlip('{{ $slip->id }}')" wire:loading.attr="disabled">Try again</button>
            <button type="button" class="btn btn-ghost btn-sm" wire:click="dismissSlip('{{ $slip->id }}')">Dismiss</button>
        </div>
    @endforeach

    <p class="ctr-stats" aria-label="Floor right now">
        <span class="stat stat-in_use"><i></i>{{ $states['in_use'] ?? 0 }} playing</span>
        <span class="stat stat-free"><i></i>{{ $states['free'] ?? 0 }} free</span>
        @if ($states['booked'] ?? 0)
            <span class="stat stat-booked"><i></i>{{ $states['booked'] }} booked</span>
        @endif
        @if ($states['blocked'] ?? 0)
            <span class="stat stat-blocked"><i></i>{{ $states['blocked'] }} blocked</span>
        @endif
    </p>

    @if ($remote)
        <h1 class="ctr-h">Tables</h1>
    @endif
    {{-- The 3D floor map. Its data is one attribute; the map itself is drawn by
         counter-map.js outside Livewire's updates. Without JavaScript, or with
         the map hidden, the cards are the floor. --}}
    <section class="ctr-floor" x-data="floorMap" :class="{ 'has-map': ready && !cards }"
             data-floor="{{ json_encode($floor, JSON_UNESCAPED_UNICODE) }}" x-on:keydown.escape.window="picked = null">
        <button type="button" class="floor-switch" x-cloak x-show="ready" x-on:click="toggle()" x-text="cards ? 'Show map' : 'Hide map'"></button>
        <div class="map turned" x-ref="map" wire:ignore role="group" aria-label="Floor map">
            {{-- ACES filmic tone mapping (Narkowicz's fit, exposure 1.25) as a lookup table on sRGB values; the names stay outside it --}}
            <svg width="0" height="0" aria-hidden="true" style="position:absolute"><filter id="aces" x="0" y="0" width="1" height="1" color-interpolation-filters="sRGB"><feComponentTransfer><feFuncR type="table" tableValues=".000 .008 .019 .037 .063 .092 .125 .161 .199 .240 .281 .324 .367 .410 .451 .492 .530 .567 .602 .634 .664 .691 .716 .739 .761 .780 .797 .813 .828 .841 .853 .864 .874 .883 .892 .900 .907 .913 .919 .924 .929"/><feFuncG type="table" tableValues=".000 .008 .019 .037 .063 .092 .125 .161 .199 .240 .281 .324 .367 .410 .451 .492 .530 .567 .602 .634 .664 .691 .716 .739 .761 .780 .797 .813 .828 .841 .853 .864 .874 .883 .892 .900 .907 .913 .919 .924 .929"/><feFuncB type="table" tableValues=".000 .008 .019 .037 .063 .092 .125 .161 .199 .240 .281 .324 .367 .410 .451 .492 .530 .567 .602 .634 .664 .691 .716 .739 .761 .780 .797 .813 .828 .841 .853 .864 .874 .883 .892 .900 .907 .913 .919 .924 .929"/></feComponentTransfer></filter></svg>
            <div class="scene"><div class="map-wrap"><div class="floor" x-ref="floor"><div class="f-edge"></div><div class="f-edge r"></div></div></div></div>
            <div class="ovl" x-ref="ovl"></div>
        </div>
        <p class="floor-hint" x-show="picked === null">Tap a table to start it or open its bill</p>
        <main class="ctr-grid" @if ($requestId) inert @endif>
            @foreach ($board['stations'] as $s)
                @include('livewire.counter.card', ['s' => $s])
            @endforeach
        </main>
    </section>

    @if ($sheet)
        <div class="scrim" wire:click="closeSheet" aria-hidden="true"></div>
        <aside class="sheet" role="dialog" aria-modal="true" aria-labelledby="sheet-title"
               wire:key="sheet-{{ $sheet }}-{{ $stationId }}-{{ $billId }}-{{ $bookingId }}-{{ $customerId }}"
               x-data x-on:keydown.escape.window="$wire.closeSheet()">
            @if ($requestId)
                <p class="asking" role="status"><i aria-hidden="true"></i>Asking the club PC…</p>
            @endif
            <div class="sheet-in" @if ($requestId) inert @endif>
                @include('livewire.counter.'.$partial)
            </div>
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
