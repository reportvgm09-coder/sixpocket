@use('App\Support\Money')
@php
    $t = $today['takings'];
    $time = fn (int $minutes) => intdiv($minutes, 60).' h '.($minutes % 60).' m';
    $cafe = $today['cafe'];
@endphp
<x-filament-panels::page>
    <div wire:poll.10s class="sp-home">
        <div class="sp-cards">
            <div class="sp-card sp-card-lead">
                <p class="sp-card-label">Takings</p>
                <p class="sp-card-figure">{{ Money::format($t['takings_paise']) }}</p>
            </div>
            <div class="sp-card">
                <p class="sp-card-label">Tables and PS5</p>
                <p class="sp-card-figure">{{ Money::format(array_sum(array_column($today['tables'], 'paise'))) }}</p>
            </div>
            <div class="sp-card">
                <p class="sp-card-label">Café</p>
                <p class="sp-card-figure">{{ Money::format($cafe['total']['paise']) }}</p>
            </div>
            <div class="sp-card">
                <p class="sp-card-label">Hours played</p>
                <p class="sp-card-figure">{{ $time(array_sum(array_column($today['tables'], 'minutes'))) }}</p>
            </div>
            <div class="sp-card">
                <p class="sp-card-label">Bills</p>
                <p class="sp-card-figure">{{ $t['bills_count'] }}</p>
            </div>
            <div class="sp-card">
                <p class="sp-card-label">Expenses</p>
                <p class="sp-card-figure">{{ Money::format($t['expenses_paise']) }}</p>
            </div>
        </div>
        <p class="sp-note">Cash {{ Money::format($t['methods']['cash']) }} · UPI {{ Money::format($t['methods']['upi']) }} · Card {{ Money::format($t['methods']['card']) }}@if ($t['methods']['credit']) · On credit {{ Money::format($t['methods']['credit']) }}@endif @if ($t['discount_count'] > 0) · Discounts {{ Money::format($t['discount_paise']) }}@endif</p>

        <section class="sp-block" aria-labelledby="sp-tables" data-now="{{ now()->getTimestampMs() }}">
            <div class="sp-block-head">
                <h2 id="sp-tables">Club tables</h2>
                <p class="sp-count">{{ count(array_filter($today['tables'], fn ($table) => $table['state'] === 'in_use')) }} of {{ count($today['tables']) }} playing</p>
                <p class="sp-live" wire:offline.remove>Live</p>
                <p class="sp-live sp-live-off" role="status" wire:offline>No internet. These figures may be old.</p>
                <a class="sp-link" href="{{ route('counter') }}">Open Tables</a>
            </div>
            @if ($today['tables'])
                <ul class="sp-stations">
                    @foreach ($today['tables'] as $table)
                        <li class="sp-station sp-station-{{ $table['state'] }}" wire:key="table-{{ $table['id'] }}">
                            <div class="sp-pic sp-pic-{{ $table['game'] }}" aria-hidden="true">
                                @if ($table['game'] === 'ps5')
                                    <i class="sp-tv"></i>
                                    <svg viewBox="0 0 120 76"><path class="sp-pad" d="M30 6C38 2 82 2 90 6c12 5 20 32 24 52 2 11-9 17-17 9L82 50H38L23 67C15 75 4 69 6 58 10 38 18 11 30 6Z"/><path class="sp-pad-dark" d="M43 6h34l-4 21H47ZM38 50l6-13h32l6 13Z"/><circle class="sp-pad-dark" cx="47" cy="38" r="8"/><circle class="sp-pad-dark" cx="73" cy="38" r="8"/></svg>
                                @endif
                            </div>
                            <div class="sp-station-body">
                                <h3>{{ $table['name'] }}</h3>
                                @if ($table['since'])
                                    @php($seconds = max(0, now()->getTimestamp() - $table['since']))
                                    <p class="sp-state"><span>Playing</span> <b data-since="{{ $table['since'] }}">{{ sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60) }}</b> <span>{{ Money::format($table['running_paise']) }}</span></p>
                                @else
                                    <p class="sp-state"><span>{{ ucfirst($table['text']) }}</span></p>
                                @endif
                                <p class="sp-made"><span><b>{{ Money::format($table['paise']) }}</b> collected</span> <span><b>{{ $time($table['minutes']) }}</b> played</span></p>
                            </div>
                            @if ($table['start'])
                                <a class="sp-go" href="{{ route('counter', ['start' => $table['start']]) }}" aria-label="Start {{ $table['name'] }}">Start</a>
                            @elseif ($table['bill'])
                                <a class="sp-go" href="{{ route('counter', ['bill' => $table['bill']]) }}" aria-label="Stop and bill {{ $table['name'] }}">Bill</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <p class="sp-small">Collected is paid table time today, after discounts. Played includes games still going.</p>
            @else
                <p class="sp-empty">No tables yet. Add them under Club, Tables.</p>
            @endif
        </section>

        <section class="sp-block" aria-labelledby="sp-cafe">
            <div class="sp-block-head">
                <h2 id="sp-cafe">Café orders by category</h2>
            </div>
            <div class="sp-panel">
                @if ($cafe['categories'])
                    <div class="sp-table-wrap">
                        <table class="sp-table sp-cafe">
                            <thead>
                                <tr><th scope="col">Category</th><th scope="col">Qty</th><th scope="col">Amount</th>@foreach ($cafe['methods'] as $method)<th scope="col">{{ $method }}</th>@endforeach</tr>
                            </thead>
                            @foreach ($cafe['categories'] as $category)
                                <tbody x-data="{ open: false }" wire:key="category-{{ $category['name'] }}">
                                    <tr class="sp-category">
                                        <th scope="row"><button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-expanded="false"><span aria-hidden="true">›</span> {{ $category['name'] }}</button></th>
                                        <td>{{ $category['qty'] }}</td>
                                        <td><b>{{ Money::format($category['paise']) }}</b></td>
                                        @foreach ($cafe['methods'] as $method)<td>{{ $category['methods'][$method] ? Money::format($category['methods'][$method]) : '–' }}</td>@endforeach
                                    </tr>
                                    @foreach ($category['items'] as $item)
                                        <tr class="sp-item" x-show="open" x-cloak wire:key="item-{{ $category['name'] }}-{{ $item['name'] }}">
                                            <th scope="row">{{ $item['name'] }}</th>
                                            <td>{{ $item['qty'] }}</td>
                                            <td>{{ Money::format($item['paise']) }}</td>
                                            @foreach ($cafe['methods'] as $method)<td>{{ $item['methods'][$method] ? Money::format($item['methods'][$method]) : '–' }}</td>@endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            @endforeach
                            <tfoot>
                                <tr><th scope="row">Total</th><td>{{ $cafe['total']['qty'] }}</td><td>{{ Money::format($cafe['total']['paise']) }}</td>@foreach ($cafe['methods'] as $method)<td>{{ Money::format($cafe['total']['methods'][$method]) }}</td>@endforeach</tr>
                            </tfoot>
                        </table>
                    </div>
                    <p class="sp-small">Paid orders, after discounts. Tap a category to see its items.</p>
                @else
                    <p class="sp-empty">No café orders paid yet today.</p>
                @endif
            </div>
        </section>
    </div>
</x-filament-panels::page>
