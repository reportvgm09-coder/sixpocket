@use('App\Support\Money')
@use('Illuminate\Support\Carbon')
@php
    $state = $s['state'];
    $label = ['free' => 'Free', 'in_use' => 'Playing', 'blocked' => 'Blocked', 'off' => 'Off'][$state];
    $session = $s['session'] ?? null;
    $until = $session && $session['expected_end_at'] ? Carbon::parse($session['expected_end_at']) : null;
    $late = $until && $until->isPast();
@endphp
<article class="card is-{{ $state }}" wire:key="station-{{ $s['id'] }}" aria-label="{{ $s['name'] }}, {{ strtolower($label) }}">
    <div class="lamp" aria-hidden="true"></div>
    <header class="card-head">
        <h2 class="card-name">{{ $s['name'] }}</h2>
        <span class="pill"><i class="dot"></i>{{ $session && $session['mode'] ? ($session['mode'] === 'double' ? '2 players' : '1 player') : $label }}</span>
    </header>

    @if ($state === 'in_use')
        <p class="card-timer" x-data x-text="$store.clock.since({{ Carbon::parse($session['started_at'])->getTimestampMs() }})">{{ intdiv($session['minutes'], 60) }}:{{ sprintf('%02d', $session['minutes'] % 60) }}:00</p>
        <p class="card-money">
            <strong>{{ Money::format($session['time_paise']) }}</strong>
            @if ($session['cafe_paise'])
                <span>+ {{ Money::format($session['cafe_paise']) }} café</span>
            @endif
        </p>
        <p class="card-meta">
            <span>{{ $session['customer'] ?? 'Walk-in' }}</span>
            <span class="{{ $late ? 'late' : '' }}">{{ $until ? ($late ? 'over since '.$until->format('g:i A') : 'till '.$until->format('g:i A')) : 'open' }}</span>
        </p>
        <div class="card-actions">
            <button type="button" class="btn btn-stop" wire:click="openBill({{ $session['bill_id'] }})">
                <svg aria-hidden="true"><use href="#i-stop"/></svg>Stop &amp; bill
            </button>
            <button type="button" class="btn btn-ghost btn-sq" wire:click="openManage({{ $s['id'] }})" aria-label="More for {{ $s['name'] }}">
                <svg aria-hidden="true"><use href="#i-dots"/></svg>
            </button>
        </div>
    @elseif ($state === 'blocked')
        <p class="card-note"><svg aria-hidden="true"><use href="#i-lock"/></svg>{{ $s['block']['reason'] }}</p>
        <p class="card-meta"><span>{{ $s['block']['until'] ? 'till '.Carbon::parse($s['block']['until'])->format('g:i A') : 'until unblocked' }}</span></p>
        <div class="card-actions">
            <button type="button" class="btn btn-ghost" wire:click="unblock({{ $s['id'] }})">Unblock</button>
        </div>
    @elseif ($state === 'off')
        <p class="card-note">Switched off by the owner.</p>
    @else
        <p class="card-idle">Lights off · ready</p>
        <div class="card-actions">
            <button type="button" class="btn btn-go" wire:click="openStart({{ $s['id'] }})">
                <svg aria-hidden="true"><use href="#i-play"/></svg>Start
            </button>
            <button type="button" class="btn btn-ghost btn-sq" wire:click="openBlock({{ $s['id'] }})" aria-label="Block {{ $s['name'] }}">
                <svg aria-hidden="true"><use href="#i-lock"/></svg>
            </button>
        </div>
    @endif
</article>
