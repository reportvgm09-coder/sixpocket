@use('App\Support\Money')
@php
    $figures = ['taxable_paise' => 'Taxable value', 'cgst_paise' => 'CGST', 'sgst_paise' => 'SGST', 'total_paise' => 'Total'];
@endphp
<x-filament-panels::page>
    @include('filament.reports.range')
    <p class="sp-small">By the date on each invoice, so a bill paid after midnight is in the next day.</p>

    @if ($report['invoices'] === 0)
        <x-filament::section>
            <p><b>No invoices in these dates.</b></p>
        </x-filament::section>
    @else
        <div class="sp-cards">
            <div class="sp-card sp-card-lead">
                <p class="sp-card-label">Invoices</p>
                <p class="sp-card-figure">{{ $report['invoices'] }}</p>
                <p class="sp-card-note">{{ $report['first'] }} to {{ $report['last'] }}</p>
            </div>
            <div class="sp-card">
                <p class="sp-card-label">Cancelled</p>
                <p class="sp-card-figure">{{ count($report['cancelled']) }}</p>
                @if ($report['cancelled'])
                    <p class="sp-card-note">{{ implode(', ', $report['cancelled']) }}</p>
                @endif
            </div>
        </div>
        <p class="sp-note">Figures are the GST stored on each bill when it was paid. Cancelled invoices are left out of them.</p>

        <x-filament::section>
            <x-slot name="heading">By GST rate</x-slot>
            <div class="sp-table-wrap">
                <table class="sp-table">
                    <thead><tr><th>Rate</th>@foreach ($figures as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($report['by_rate'] as $row)
                            <tr><td>{{ Money::rate($row['rate_bp']) }}</td>@foreach ($figures as $key => $label)<td>{{ Money::format($row[$key]) }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">By SAC or HSN code</x-slot>
            <div class="sp-table-wrap">
                <table class="sp-table">
                    <thead><tr><th>Code</th>@foreach ($figures as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($report['by_code'] as $row)
                            <tr>
                                <td>{{ $row['hsn_sac'] !== '' ? (str_starts_with($row['hsn_sac'], '99') ? 'SAC ' : 'HSN ').$row['hsn_sac'] : '—' }}</td>
                                @foreach ($figures as $key => $label)<td>{{ Money::format($row[$key]) }}</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Invoices to GST-registered buyers</x-slot>
            @if ($report['b2b'])
                <div class="sp-table-wrap">
                    <table class="sp-table">
                        <thead><tr><th>Invoice</th><th>Buyer</th><th>GSTIN</th><th>Taxable value</th><th>GST</th><th>Total</th></tr></thead>
                        <tbody>
                            @foreach ($report['b2b'] as $row)
                                <tr>
                                    <td>{{ $row['invoice_number'] }}</td><td>{{ $row['buyer_name'] }}</td><td>{{ $row['buyer_gstin'] }}</td>
                                    <td>{{ Money::format($row['taxable_paise']) }}</td><td>{{ Money::format($row['tax_paise']) }}</td><td>{{ Money::format($row['total_paise']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="sp-small">None in these dates.</p>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
