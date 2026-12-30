@use('App\Support\Money')
@include('livewire.counter.sheet-head', ['eyebrow' => 'Bills', 'heading' => 'Open bills'])

<div class="sheet-body">
    @forelse ($board['open_bills'] as $open)
        <button type="button" class="bill-row" wire:click="openBill('{{ $open['id'] }}')" wire:key="open-{{ $open['id'] }}">
            <span class="bill-row-name">{{ $open['label'] }}</span>
            <span class="tag {{ $open['running'] ? 'tag-live' : 'tag-due' }}">{{ $open['running'] ? 'playing' : ($open['share'] ? 'To pay now' : 'to pay') }}</span>
            <strong>{{ Money::format($open['total_paise']) }}</strong>
        </button>
    @empty
        <p class="empty">No open bills. Every table is settled.</p>
    @endforelse

    @if ($paidToday->isNotEmpty())
        <h3 class="sheet-sub">Paid today</h3>
        @foreach ($paidToday as $paid)
            <button type="button" class="bill-row" wire:click="openBill('{{ $paid->id }}')" wire:key="paid-{{ $paid->id }}">
                <span class="bill-row-name">{{ $paid->invoice_number }} <small>{{ $paid->paid_at->format('g:i A') }}</small></span>
                @if ($paid->isCancelled())
                    <span class="tag tag-cancelled">cancelled</span>
                @endif
                <strong>{{ Money::format($paid->total_paise) }}</strong>
            </button>
        @endforeach
    @endif
</div>

@unless ($remote)
<footer class="sheet-foot">
    <button type="button" class="btn btn-ghost btn-lg btn-block" wire:click="openCafeBill">
        <svg aria-hidden="true"><use href="#i-cup"/></svg>New café bill
    </button>
</footer>
@endunless
