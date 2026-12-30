@use('App\Support\Money')
@use('App\Booking\BookingDetails')
@use('Illuminate\Support\Carbon')
@php
    $state = $s['state'];
    $label = ['free' => 'Free', 'booked' => 'Booked', 'in_use' => 'Playing', 'blocked' => 'Blocked', 'off' => 'Off'][$state];
    $session = $s['session'] ?? null;
    $light = $lights[$s['id']] ?? null;
    $next = $s['next'];
    $nextAt = $next ? Carbon::parse($next['starts_at']) : null;
    $mode = $session['mode'] ?? ($state === 'booked' ? $next['mode'] : null);
    $until = $session && $session['expected_end_at'] ? Carbon::parse($session['expected_end_at']) : null;
    $late = $until && $until->isPast();
@endphp
<article class="card is-{{ $state }}" wire:key="station-{{ $s['id'] }}" aria-label="{{ $s['name'] }}, {{ strtolower($label) }}" data-station="{{ $s['id'] }}" :class="{ 'is-picked': picked === {{ $s['id'] }} }">
    <div class="card-lamp" aria-hidden="true"></div>
    <header class="card-head">
        <h2 class="card-name">{{ $s['name'] }}</h2>
        <span class="pill"><i class="dot"></i>{{ $mode ? ($state === 'booked' ? $label.' · ' : '').($mode === 'double' ? '2 players' : '1 player') : $label }}</span>
    </header>

    @if ($next && $next['clash'])
        <button type="button" class="card-warn" @disabled($remote) wire:click="openBooking('{{ $next['id'] }}')">
            <svg aria-hidden="true"><use href="#i-alert"/></svg>Double-booked with {{ $next['clash'] }}
        </button>
    @endif

    @if ($state === 'in_use')
        <p class="card-timer" x-data x-text="$store.clock.since({{ Carbon::parse($session['started_at'])->getTimestampMs() }})">{{ intdiv($session['minutes'], 60) }}:{{ sprintf('%02d', $session['minutes'] % 60) }}:00</p>
        <p class="card-money">
            <strong>{{ Money::format($session['time_paise']) }}</strong>
            @if ($session['cafe_paise'])
                <span>+ {{ Money::format($session['cafe_paise']) }} café</span>
            @endif
        </p>
        <p class="card-meta">
            <span>@if ($session['players']){{ $session['players'] }}@else{{ $session['customer'] ?? 'Walk-in' }} <x-member-tag :label="$session['member']"/>@endif</span>
            <span class="{{ $late ? 'late' : '' }}">{{ $until ? ($late ? 'over since '.$until->format('g:i A') : 'till '.$until->format('g:i A')) : 'open' }}</span>
        </p>
        @if ($light)
            @include('livewire.counter.card-light', ['light' => $light, 'playing' => true, 'id' => $s['id'], 'name' => $s['name']])
        @endif
        @if ($s['overrun'])
            <button type="button" class="card-warn" @disabled($remote) wire:click="openBooking('{{ $next['id'] }}')">
                <svg aria-hidden="true"><use href="#i-alert"/></svg>{{ $next['customer'] ?? 'A booking' }} booked {{ $nextAt->format('g:i A') }}
            </button>
        @elseif ($next)
            <p class="card-next">Next: {{ $next['customer'] ?? 'booking' }} · {{ $nextAt->format('g:i A') }}</p>
        @endif
        <div class="card-actions">
            <button type="button" class="btn btn-stop" wire:click="openBill('{{ $session['bill_id'] }}')">
                <svg aria-hidden="true"><use href="#i-stop"/></svg>Stop &amp; bill
            </button>
            <button type="button" class="btn btn-ghost btn-sq" wire:click="openManage({{ $s['id'] }})" aria-label="More for {{ $s['name'] }}">
                <svg aria-hidden="true"><use href="#i-dots"/></svg>
            </button>
        </div>
    @elseif ($state === 'booked')
        @php
            $wait = (int) round(now()->diffInSeconds($nextAt, false) / 60);
        @endphp
        <div class="card-booked">
            <strong>{{ $next['customer'] ?? 'Booked' }} <x-member-tag :label="$next['member']"/></strong>
            <span>{{ BookingDetails::timeRange($nextAt, Carbon::parse($next['ends_at'])) }}</span>
        </div>
        <p class="card-meta">
            <span>Booked {{ $next['source'] === 'phone' ? 'by phone' : 'online' }} · needs code</span>
            <span class="{{ $wait < 0 ? 'late' : '' }}">{{ $wait > 0 ? "in {$wait} min" : ($wait === 0 ? 'due now' : abs($wait).' min late') }}</span>
        </p>
        @if ($light)
            @include('livewire.counter.card-light', ['light' => $light, 'playing' => false, 'id' => $s['id'], 'name' => $s['name']])
        @endif
        @if ($next['no_shows'] >= 2)
            <p class="flag"><svg aria-hidden="true"><use href="#i-alert"/></svg>{{ $next['no_shows'] }} no-shows on this number</p>
        @endif
        <div class="card-actions">
            <button type="button" class="btn btn-go" @disabled($cannotAsk) wire:click="openStart({{ $s['id'] }})" wire:loading.attr="disabled">
                <svg aria-hidden="true"><use href="#i-play"/></svg>Start
            </button>
            @unless ($remote)
            <button type="button" class="btn btn-ghost btn-sq" wire:click="openBooking('{{ $next['id'] }}')" aria-label="Booking on {{ $s['name'] }}">
                <svg aria-hidden="true"><use href="#i-dots"/></svg>
            </button>
            @endunless
        </div>
    @elseif ($state === 'blocked')
        <p class="card-note"><svg aria-hidden="true"><use href="#i-lock"/></svg>{{ $s['block']['reason'] }}</p>
        <p class="card-meta"><span>{{ $s['block']['until'] ? 'till '.Carbon::parse($s['block']['until'])->format('g:i A') : 'until unblocked' }}</span></p>
        @if ($light)
            @include('livewire.counter.card-light', ['light' => $light, 'playing' => false, 'id' => $s['id'], 'name' => $s['name']])
        @endif
        <div class="card-actions">
            @unless ($remote)
                <button type="button" class="btn btn-ghost" wire:click="unblock({{ $s['id'] }})">Unblock</button>
            @endunless
        </div>
    @elseif ($state === 'off')
        <p class="card-note">Switched off by the owner.</p>
    @else
        @if ($light)
            @include('livewire.counter.card-light', ['light' => $light, 'playing' => false, 'id' => $s['id'], 'name' => $s['name'], 'idle' => $light['noun'] === 'TV' ? 'TV off · ready' : 'Light off · ready'])
        @else
            <p class="card-idle">Lights off · ready</p>
        @endif
        @if ($next)
            <p class="card-next">Next: {{ $next['customer'] ?? 'booking' }} · {{ $nextAt->format('g:i A') }}</p>
        @endif
        <div class="card-actions">
            <button type="button" class="btn btn-go" @disabled($cannotAsk) wire:click="openStart({{ $s['id'] }})">
                <svg aria-hidden="true"><use href="#i-play"/></svg>Start
            </button>
            @unless ($remote)
            <button type="button" class="btn btn-ghost btn-sq" wire:click="openPhone({{ $s['id'] }})" aria-label="Phone booking for {{ $s['name'] }}">
                <svg aria-hidden="true"><use href="#i-phone"/></svg>
            </button>
            <button type="button" class="btn btn-ghost btn-sq" wire:click="openBlock({{ $s['id'] }})" aria-label="Block {{ $s['name'] }}">
                <svg aria-hidden="true"><use href="#i-lock"/></svg>
            </button>
            @endunless
        </div>
    @endif
</article>
