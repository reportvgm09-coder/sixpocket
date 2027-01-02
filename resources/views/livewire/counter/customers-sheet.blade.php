@use('App\Support\Money')
@include('livewire.counter.sheet-head', ['eyebrow' => 'Customers', 'heading' => 'Find a customer'])

<div class="sheet-body">
    <input class="inp" type="search" wire:model.live.debounce.300ms="customerSearch" autocomplete="off" placeholder="Name or mobile number" aria-label="Search by name or mobile number">

    <button type="button" class="btn btn-ghost btn-block" wire:click="openAddCustomer" wire:loading.attr="disabled">Add customer</button>

    @forelse ($people as $p)
        <button type="button" class="bk-row" wire:click="openCustomer({{ $p['id'] }})" wire:key="cust-{{ $p['id'] }}">
            <span class="bk-main">
                <strong>{{ $p['name'] }}</strong>
                @if ($p['phone'] !== $p['name'])
                    <span>{{ $p['phone'] }}</span>
                @endif
            </span>
            <x-member-tag :label="$p['member']"/>
            @if ($p['balance'] > 0)
                <span class="flag">Owes {{ Money::format($p['balance']) }}</span>
            @elseif ($p['balance'] < 0)
                <span class="tag">Club owes {{ Money::format(-$p['balance']) }}</span>
            @endif
        </button>
    @empty
        <p class="empty">{{ trim($customerSearch) === '' ? 'No customers yet.' : 'Nobody found.' }}</p>
    @endforelse
</div>
