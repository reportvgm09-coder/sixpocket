@use('App\Support\Money')
@use('App\Models\Payment')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Invoice {{ $bill->invoice_number }} · {{ $club->name }}</title>
    @vite('resources/css/invoice.css')
</head>
<body>
    <main class="receipt">
        <header class="seller">
            <p class="trade">{{ $club->name }}</p>
            <p class="legal">{{ $club->legal_name }}</p>
            <p>{{ $club->address }}</p>
            <p>GSTIN {{ $club->gstin }}</p>
            <p>{{ $club->state }} ({{ $club->state_code }})</p>
        </header>

        <section class="meta">
            <h1>Tax invoice</h1>
            @if ($bill->isCancelled())
                <p class="stamp" role="status">Cancelled</p>
                <p class="stamp-note">This invoice was cancelled on {{ $bill->cancelled_at->format('j M Y') }}.</p>
            @endif
            <dl>
                <div><dt>Invoice</dt><dd>{{ $bill->invoice_number }}</dd></div>
                <div><dt>Date</dt><dd>{{ $bill->paid_at->format('j M Y, g:i A') }}</dd></div>
                <div><dt>Place of supply</dt><dd>{{ $club->state }} ({{ $club->state_code }})</dd></div>
            </dl>
            @if ($bill->buyer_gstin)
                <div class="buyer">
                    <p class="label">Billed to</p>
                    <p>{{ $bill->buyer_name }}</p>
                    <p>GSTIN {{ $bill->buyer_gstin }}</p>
                </div>
            @endif
        </section>

        <table class="items">
            <thead>
                <tr><th scope="col">Item</th><th scope="col" class="num">Qty</th><th scope="col" class="num">Amount</th></tr>
            </thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr>
                        <td>
                            {{ $line->description }}
                            <small>{{ str_starts_with($line->hsn_sac, '99') ? 'SAC' : 'HSN' }} {{ $line->hsn_sac }} · GST {{ Money::rate($line->tax_rate_bp) }}</small>
                        </td>
                        <td class="num">{{ $line->qty }}</td>
                        <td class="num">{{ Money::format($line->total_paise) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <dl class="sums">
            <div><dt>Subtotal</dt><dd>{{ Money::format($bill->subtotal_paise) }}</dd></div>
            @if ($bill->discount_paise)
                <div><dt>Discount <small>{{ $bill->discount_reason }}</small></dt><dd>-{{ Money::format($bill->discount_paise) }}</dd></div>
            @endif
        </dl>

        <table class="tax">
            <caption>GST included in the prices</caption>
            <thead>
                <tr><th scope="col">Rate</th><th scope="col" class="num">Taxable</th><th scope="col" class="num">Tax</th></tr>
            </thead>
            <tbody>
                @foreach ($taxByRate as $bp => $tax)
                    <tr class="rate">
                        <th scope="row">{{ Money::rate($bp) }}</th>
                        <td class="num">{{ Money::format($tax['taxable_paise']) }}</td>
                        <td class="num">{{ Money::format($tax['cgst_paise'] + $tax['sgst_paise']) }}</td>
                    </tr>
                    <tr class="split"><td>CGST {{ Money::rate(intdiv($bp, 2)) }}</td><td></td><td class="num">{{ Money::format($tax['cgst_paise']) }}</td></tr>
                    <tr class="split"><td>SGST {{ Money::rate($bp - intdiv($bp, 2)) }}</td><td></td><td class="num">{{ Money::format($tax['sgst_paise']) }}</td></tr>
                @endforeach
            </tbody>
        </table>

        <dl class="sums">
            <div><dt>Round off</dt><dd>{{ Money::format($bill->round_off_paise) }}</dd></div>
            <div class="total"><dt>Total</dt><dd>{{ Money::format($bill->total_paise) }}</dd></div>
            @foreach ($bill->payments as $payment)
                <div class="paid"><dt>{{ Payment::METHODS[$payment->method] }}</dt><dd>{{ Money::format($payment->amount_paise) }}</dd></div>
            @endforeach
        </dl>

        <p class="thanks">Thank you for playing at {{ $club->name }}.</p>
    </main>

    <nav class="actions" aria-label="Invoice">
        <button type="button" onclick="window.print()">Print</button>
        <a href="{{ $bill->whatsappUrl() }}" rel="noopener noreferrer" target="_blank">Share on WhatsApp</a>
    </nav>

    @if ($print)
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
</body>
</html>
