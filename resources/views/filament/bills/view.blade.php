@use('App\Support\Money')
@use('App\Models\Payment')
@use('App\Filament\Resources\Bills\BillResource')
@php
    $when = fn ($at) => $at?->format('j M Y, g:i A');
@endphp
<x-filament-panels::page>
    <div class="sp-cards">
        <div class="sp-card sp-card-lead">
            <p class="sp-card-label">{{ BillResource::STATUSES[$bill->status] ?? $bill->status }}</p>
            <p class="sp-card-figure">{{ Money::format($summary['total_paise']) }}</p>
            <p class="sp-card-note">{{ $what }}</p>
        </div>
    </div>

    @if ($bill->isCancelled())
        <div class="sp-freshness" role="status">
            <p><b>Cancelled</b> {{ $when($bill->cancelled_at) }} by {{ $bill->canceller?->name ?? 'someone' }}: {{ $bill->cancel_reason }}</p>
        </div>
    @endif

    <x-filament::section>
        <x-slot name="heading">Lines</x-slot>
        <div class="sp-table-wrap">
            <table class="sp-table">
                <thead><tr><th>Item</th><th>Qty</th><th>Amount</th><th>GST</th><th>Taxable value</th><th>CGST</th><th>SGST</th></tr></thead>
                <tbody>
                    @foreach ($summary['lines'] as $line)
                        <tr>
                            <td>{{ $line['description'] }}@if ($line['running']) <small>(still playing)</small>@endif</td>
                            <td>{{ $line['qty'] }}</td>
                            <td>{{ Money::format($line['amount_paise']) }}</td>
                            <td>{{ Money::rate($line['rate_bp']) }}</td>
                            <td>{{ Money::format($line['taxable_paise']) }}</td>
                            <td>{{ Money::format($line['cgst_paise']) }}</td>
                            <td>{{ Money::format($line['sgst_paise']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <dl class="sp-dl" style="margin-top: 1rem; max-width: 22rem; margin-left: auto;">
            <dt>Subtotal</dt><dd>{{ Money::format($summary['subtotal_paise']) }}</dd>
            @if ($summary['discount_paise'] > 0)
                <dt>Discount @if ($bill->discount_reason) · {{ $bill->discount_reason }} @endif</dt><dd>−{{ Money::format($summary['discount_paise']) }}</dd>
            @endif
            @if ($summary['round_off_paise'] !== 0)
                <dt>Round-off</dt><dd>{{ Money::format($summary['round_off_paise']) }}</dd>
            @endif
            <dt><b>Total</b></dt><dd><b>{{ Money::format($summary['total_paise']) }}</b></dd>
        </dl>
    </x-filament::section>

    <div class="sp-grid">
        <x-filament::section>
            <x-slot name="heading">Payments</x-slot>
            @forelse ($bill->payments as $payment)
                <p>{{ Payment::METHODS[$payment->method] ?? $payment->method }} {{ Money::format($payment->amount_paise) }}
                    <span class="sp-small">· {{ $payment->user?->name }} · {{ $payment->created_at->format('g:i A') }}</span></p>
            @empty
                <p class="sp-small">Not paid yet.</p>
            @endforelse
            @if ($bill->buyer_gstin)
                <p class="sp-small">GST bill to {{ $bill->buyer_name }} · {{ $bill->buyer_gstin }}</p>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Who</x-slot>
            <dl class="sp-dl">
                <dt>Opened</dt><dd>{{ $bill->opener?->name }} · {{ $when($bill->created_at) }}</dd>
                @if ($bill->paid_at)
                    <dt>Paid</dt><dd>{{ $bill->closer?->name }} · {{ $when($bill->paid_at) }}</dd>
                @endif
                @if ($bill->cancelled_at)
                    <dt>Cancelled</dt><dd>{{ $bill->canceller?->name }} · {{ $when($bill->cancelled_at) }}</dd>
                @endif
            </dl>
            @if (! $bill->isOpen())
                <p style="margin-top: 0.75rem;"><a href="{{ $bill->invoiceUrl() }}" target="_blank" rel="noopener" style="text-decoration: underline;">Customer invoice page</a></p>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
