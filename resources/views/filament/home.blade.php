@use('App\Support\Money')
@php
    $t = $today['takings'];
    $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
@endphp
<x-filament-panels::page>
    <div wire:poll.30s class="sp-home">
        <div class="sp-cards">
            <div class="sp-card sp-card-lead">
                <p class="sp-card-label">Takings</p>
                <p class="sp-card-figure">{{ Money::format($t['takings_paise']) }}</p>
            </div>
            <div class="sp-card">
                <p class="sp-card-label">Tables</p>
                <p class="sp-card-figure">{{ Money::format(array_sum($t['tables_paise'])) }}</p>
            </div>
            <div class="sp-card">
                <p class="sp-card-label">Café</p>
                <p class="sp-card-figure">{{ Money::format($t['cafe_paise']) }}</p>
            </div>
            <div class="sp-card">
                <p class="sp-card-label">Bills</p>
                <p class="sp-card-figure">{{ $t['bills_count'] }}</p>
            </div>
        </div>
        <p class="sp-note">Cash {{ Money::format($t['methods']['cash']) }} · UPI {{ Money::format($t['methods']['upi']) }} · Card {{ Money::format($t['methods']['card']) }}@if ($t['methods']['credit']) · On credit {{ Money::format($t['methods']['credit']) }}@endif @if ($t['discount_count'] > 0) · Discounts {{ Money::format($t['discount_paise']) }}@endif</p>

        @if (array_sum($t['collected']))
            <p class="sp-note">Credit collected today {{ Money::format(array_sum($t['collected'])) }}</p>
        @endif
        @if ($today['owed_count'])
            <p class="sp-note"><a class="sp-link" href="{{ \App\Filament\Resources\Customers\CustomerResource::getUrl('index') }}">Owed to the club {{ Money::format($today['owed_paise']) }} · {{ $plural($today['owed_count'], 'person', 'people') }}</a></p>
        @endif

        <div class="sp-grid">
            <x-filament::section>
                <x-slot name="heading">Now</x-slot>
                <ul class="sp-floor">
                    @foreach ($today['floor'] as $station)
                        <li class="sp-floor-{{ $station['state'] }}"><b>{{ $station['name'] }}</b> <span>{{ $station['text'] }}</span>
                            @if ($station['start'])
                                <a class="sp-link" href="{{ route('counter', ['start' => $station['start']]) }}" aria-label="Start {{ $station['name'] }}">Start</a>
                            @elseif ($station['bill'])
                                <a class="sp-link" href="{{ route('counter', ['bill' => $station['bill']]) }}" aria-label="Stop and bill {{ $station['name'] }}">Stop &amp; bill</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <x-filament::button tag="a" :href="route('counter')">Tables</x-filament::button>
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Next bookings</x-slot>
                @forelse ($today['next_bookings'] as $booking)
                    <p><b>{{ $booking['time'] }}</b> {{ $booking['station'] }}@if ($booking['customer']) · {{ $booking['customer'] }}@endif</p>
                @empty
                    <p class="sp-small">No more bookings today.</p>
                @endforelse
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">Money</x-slot>
                <p>{{ $plural($today['open_bills']['count'], 'open bill', 'open bills') }} · {{ Money::format($today['open_bills']['total_paise']) }}</p>
                <p>Expenses today {{ Money::format($today['expenses_paise']) }}</p>
                @if ($today['last_count'])
                    <p>Last cash count {{ $today['last_count']['at'] }}: {{ $today['last_count']['difference'] }}</p>
                @else
                    <p class="sp-small">No cash count yet.</p>
                @endif
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
