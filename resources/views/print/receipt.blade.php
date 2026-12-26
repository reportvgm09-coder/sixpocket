@use('App\Support\Money')
@use('App\Models\Payment')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $bill->invoice_number }}</title>
    @include('print.style')
</head>
<body>
    <div class="c">
        <h1>{{ $club->name }}</h1>
        <p>{{ $club->legal_name }}</p>
        <p>{{ $club->address }}</p>
        <p>GSTIN {{ $club->gstin }}</p>
        <p>{{ $club->state }} ({{ $club->state_code }})</p>
    </div>
    <hr>
    <h2 class="c">Tax invoice</h2>
    @if ($bill->isCancelled())
        <p class="stamp c">CANCELLED</p>
        <p class="c">Cancelled on {{ $bill->cancelled_at->format('j M Y') }}</p>
    @endif
    <p>Invoice {{ $bill->invoice_number }}</p>
    <p>{{ $bill->paid_at->format('j M Y, g:i A') }}</p>
    <p>Place of supply: {{ $club->state }} ({{ $club->state_code }})</p>
    @if ($bill->buyer_gstin)
        <p>Billed to {{ $bill->buyer_name }}<br>GSTIN {{ $bill->buyer_gstin }}</p>
    @endif
    <hr>
    <table>
        <tr><th>Item</th><th class="num">Qty</th><th class="num">Amount</th></tr>
        @foreach ($bill->lines as $line)
            <tr>
                <td>{{ $line->description }}<small>{{ str_starts_with($line->hsn_sac, '99') ? 'SAC' : 'HSN' }} {{ $line->hsn_sac }} · GST {{ Money::rate($line->tax_rate_bp) }}</small></td>
                <td class="num">{{ $line->qty }}</td>
                <td class="num">{{ Money::format($line->total_paise) }}</td>
            </tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>Subtotal</td><td class="num">{{ Money::format($bill->subtotal_paise) }}</td></tr>
        @if ($bill->discount_paise)
            <tr><td>Discount<small>{{ $bill->discount_reason }}</small></td><td class="num">-{{ Money::format($bill->discount_paise) }}</td></tr>
        @endif
    </table>
    <hr>
    <table>
        <tr><th>GST included</th><th class="num">Taxable</th><th class="num">Tax</th></tr>
        @foreach ($taxByRate as $bp => $tax)
            <tr><th>{{ Money::rate($bp) }}</th><td class="num">{{ Money::format($tax['taxable_paise']) }}</td><td class="num">{{ Money::format($tax['cgst_paise'] + $tax['sgst_paise']) }}</td></tr>
            <tr><td>CGST {{ Money::rate(intdiv($bp, 2)) }}</td><td></td><td class="num">{{ Money::format($tax['cgst_paise']) }}</td></tr>
            <tr><td>SGST {{ Money::rate($bp - intdiv($bp, 2)) }}</td><td></td><td class="num">{{ Money::format($tax['sgst_paise']) }}</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>Round off</td><td class="num">{{ Money::format($bill->round_off_paise) }}</td></tr>
        <tr class="total"><td>Total</td><td class="num">{{ Money::format($bill->total_paise) }}</td></tr>
        @foreach ($bill->payments as $payment)
            <tr><td>{{ Payment::METHODS[$payment->method] }}</td><td class="num">{{ Money::format($payment->amount_paise) }}</td></tr>
        @endforeach
    </table>
    <hr>
    <p class="c">Thank you for playing at {{ $club->name }}.</p>
</body>
</html>
