@use('App\Support\Money')
@include('livewire.counter.sheet-head', ['eyebrow' => 'Customers', 'heading' => 'Who’s playing'])

<div class="sheet-body">
    <input class="inp" type="search" wire:model.live.debounce.300ms="customerSearch" autocomplete="off" placeholder="Name or mobile number" aria-label="Search by name or mobile number">

    @forelse ($people as $p)
        <button type="button" class="bk-row" wire:click="openCustomer({{ $p['id'] }})" wire:key="cust-{{ $p['id'] }}">
            <span class="bk-main">
                <strong>{{ $p['name'] }}</strong>
                <span>{{ $p['phone'] }}</span>
            </span>
            @if ($p['member'])
                <span class="tag tag-member">Member</span>
            @endif
            @if ($p['balance'] > 0)
                <span class="flag">Owes {{ Money::format($p['balance']) }}</span>
            @elseif ($p['balance'] < 0)
                <span class="tag">Club owes {{ Money::format(-$p['balance']) }}</span>
            @endif
        </button>
    @empty
        <p class="empty">{{ trim($customerSearch) === '' ? 'No customers yet. Add a mobile number when you start a table.' : 'Nobody found.' }}</p>
    @endforelse
</div>
