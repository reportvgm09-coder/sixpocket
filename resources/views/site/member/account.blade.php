@use('App\Support\Money')
<x-layouts.site title="My account · The Six Pocket" robots="noindex" class="page-member">
    <div class="shell">
        @include('site.partials.header')

        <main class="page member-page">
            @if (session('status'))
                <p class="flash flash-ok" role="status">{{ session('status') }}</p>
            @endif
            @if (session('error'))
                <p class="flash flash-error" role="alert">{{ session('error') }}</p>
            @endif

            <p class="eyebrow">My account</p>
            <h1 class="page-h">{{ $customer->displayName() }}</h1>
            <p class="member-type">{{ $label }}{{ $label === 'Exclusive' ? ' member' : '' }}</p>

            <section class="owed {{ $balance > 0 ? 'is-owing' : '' }}" aria-label="Balance">
                <span>{{ $balance < 0 ? 'The club owes you' : 'You owe' }}</span>
                <strong>{{ Money::format(abs($balance)) }}</strong>
                <small>{{ $balance > 0 ? 'Pay at the counter' : ($balance < 0 ? 'Ask at the counter' : 'Nothing to pay') }}</small>
            </section>

            <a class="btn btn-pink member-book" href="{{ route('home') }}#book">Book a table</a>

            <h2 class="member-h">Coming up</h2>
            @forelse ($bookings as $b)
                <article class="ticket mine">
                    <a class="mine-link" href="{{ $b['details']['url'] }}">
                        <span><b>{{ $b['details']['station'] }}</b><small>{{ $b['details']['when'] }}</small></span>
                        <span class="mine-r"><b>{{ $b['details']['code'] }}</b><small>{{ $b['details']['price'] }}</small></span>
                    </a>
                    @if ($b['cancel'])
                        <form method="POST" action="{{ route('booking.cancel', $b['details']['code']) }}" onsubmit="return confirm('Cancel this booking? The table goes back on sale.')">
                            @csrf
                            <input type="hidden" name="k" value="{{ $b['key'] }}">
                            <input type="hidden" name="from" value="account">
                            <button class="btn-quiet" type="submit">Cancel booking</button>
                        </form>
                    @elseif ($b['note'])
                        <p class="mine-note">{{ $b['note'] }}</p>
                    @endif
                </article>
            @empty
                <p class="lead">Nothing booked.</p>
            @endforelse

            <h2 class="member-h">Past visits</h2>
            @if ($visits->isEmpty())
                <p class="lead">Your games and bills show here after you play.</p>
            @else
                <div class="ticket">
                    @foreach ($visits as $visit)
                        @php($bill = $visit['bill'])
                        @if (! $bill)
                            <p class="mine-link"><span><b>{{ $visit['at']->format('D j M Y') }}</b><small>Played: {{ $visit['station'] }}</small></span></p>
                            @continue
                        @endif
                        <a class="mine-link" href="{{ $bill->invoiceUrl() }}">
                            <span><b>{{ $bill->paid_at->format('D j M Y') }}</b><small>Bill {{ $bill->invoice_number }}</small></span>
                            <span class="mine-r"><b>{{ Money::format($bill->total_paise) }}</b><small>View bill</small></span>
                        </a>
                    @endforeach
                </div>
            @endif

            <form class="cancel" method="POST" action="{{ route('member.logout') }}">
                @csrf
                <button class="btn btn-quiet" type="submit">Sign out</button>
            </form>
        </main>
    </div>
</x-layouts.site>
