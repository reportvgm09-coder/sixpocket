@use('App\Support\Money')
@use('App\Reports\TakingsReport')
@php
    $t = $report['totals'];
    $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
    $tables = array_sum($t['tables_paise']);
@endphp
<x-filament-panels::page>
    @include('filament.reports.range')

    <div class="sp-cards">
        <div class="sp-card sp-card-lead">
            <p class="sp-card-label">Takings</p>
            <p class="sp-card-figure">{{ Money::format($t['takings_paise']) }}</p>
            <p class="sp-card-note">{{ $plural($t['bills_count'], 'paid bill', 'paid bills') }}</p>
        </div>
        <div class="sp-card">
            <p class="sp-card-label">Table time</p>
            <p class="sp-card-figure">{{ Money::format($tables) }}</p>
        </div>
        <div class="sp-card">
            <p class="sp-card-label">Café</p>
            <p class="sp-card-figure">{{ Money::format($t['cafe_paise']) }}</p>
        </div>
        <div class="sp-card">
            <p class="sp-card-label">Expenses</p>
            <p class="sp-card-figure">{{ Money::format($t['expenses_paise']) }}</p>
        </div>
        <div class="sp-card">
            <p class="sp-card-label">Takings minus expenses</p>
            <p class="sp-card-figure">{{ Money::format($t['net_paise']) }}</p>
        </div>
    </div>
    <p class="sp-note">
        GST inside the takings: {{ Money::format($t['gst_paise']) }}. Takings minus GST and expenses: <b>{{ Money::format($t['net_after_gst_paise']) }}</b>.
        Table time and café are before discounts.
    </p>

    <div class="sp-grid">
        <x-filament::section>
            <x-slot name="heading">Paid by</x-slot>
            <dl class="sp-dl">
                <dt>Cash</dt><dd>{{ Money::format($t['methods']['cash']) }}</dd>
                <dt>UPI</dt><dd>{{ Money::format($t['methods']['upi']) }}</dd>
                <dt>Card</dt><dd>{{ Money::format($t['methods']['card']) }}</dd>
                <dt>On credit</dt><dd>{{ Money::format($t['methods']['credit']) }}</dd>
            </dl>
            <p class="sp-small">A bill split between two methods counts in both.</p>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Credit collected</x-slot>
            <dl class="sp-dl">
                <dt>Cash</dt><dd>{{ Money::format($t['collected']['cash']) }}</dd>
                <dt>UPI</dt><dd>{{ Money::format($t['collected']['upi']) }}</dd>
                <dt>Card</dt><dd>{{ Money::format($t['collected']['card']) }}</dd>
                <dt>Written off</dt><dd>{{ Money::format($t['written_off_paise']) }}</dd>
            </dl>
            <p class="sp-small">Not counted in takings: the bill already was.</p>
            @if ($owed->isNotEmpty())
                <p class="sp-small"><a class="sp-link" href="{{ \App\Filament\Resources\Customers\CustomerResource::getUrl('index') }}">Owed to the club now {{ Money::format($owed->sum()) }} · {{ $plural($owed->count(), 'person', 'people') }}</a></p>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Table time by game</x-slot>
            <dl class="sp-dl">
                @foreach (TakingsReport::GAMES as $key => $label)
                    <dt>{{ $label }}</dt><dd>{{ Money::format($t['tables_paise'][$key]) }}</dd>
                @endforeach
            </dl>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Discounts</x-slot>
            <p><b>{{ Money::format($t['discount_paise']) }}</b> on {{ $plural($t['discount_count'], 'bill', 'bills') }}</p>
            @if ($t['discount_reasons'])
                <p class="sp-small">{{ implode(' · ', $t['discount_reasons']) }}</p>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Games started</x-slot>
            <dl class="sp-dl">
                @foreach (TakingsReport::SESSIONS as $key => $label)
                    <dt>{{ $label }}</dt><dd>{{ $t['sessions'][$key] }}</dd>
                @endforeach
                <dt>No-shows</dt><dd>{{ $t['no_shows'] }}</dd>
            </dl>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Cancelled bills</x-slot>
            <p><b>{{ $t['cancelled_count'] }}</b> · {{ Money::format($t['cancelled_paise']) }}</p>
            <p class="sp-small">Not counted in takings.</p>
        </x-filament::section>
    </div>

    <x-filament::section>
        <x-slot name="heading">By day</x-slot>
        <div class="sp-table-wrap">
            <table class="sp-table">
                <thead>
                    <tr><th>Day</th><th>Takings</th><th>Tables</th><th>Café</th><th>Cash</th><th>UPI</th><th>Card</th><th>On credit</th><th>Collected</th><th>Expenses</th><th>Takings − expenses</th></tr>
                </thead>
                <tbody>
                    @foreach (array_reverse($report['days']) as $day)
                        <tr @class(['sp-quiet' => $day['bills_count'] === 0 && $day['expenses_paise'] === 0 && ! array_sum($day['collected'])])>
                            <td>{{ \Carbon\CarbonImmutable::parse($day['day'])->format('D j M') }}</td>
                            <td><b>{{ Money::format($day['takings_paise']) }}</b></td>
                            <td>{{ Money::format(array_sum($day['tables_paise'])) }}</td>
                            <td>{{ Money::format($day['cafe_paise']) }}</td>
                            <td>{{ Money::format($day['methods']['cash']) }}</td>
                            <td>{{ Money::format($day['methods']['upi']) }}</td>
                            <td>{{ Money::format($day['methods']['card']) }}</td>
                            <td>{{ Money::format($day['methods']['credit']) }}</td>
                            <td>{{ Money::format(array_sum($day['collected'])) }}</td>
                            <td>{{ Money::format($day['expenses_paise']) }}</td>
                            <td>{{ Money::format($day['net_paise']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
