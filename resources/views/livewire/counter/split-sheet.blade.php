@use('App\Support\Money')
@php($words = [0 => 'All paid', 1 => 'One still to pay', 2 => 'Two still to pay', 3 => 'Three still to pay'])
@include('livewire.counter.sheet-head', ['eyebrow' => $label.' · split between '.count($shares), 'heading' => $words[$toPay] ?? "{$toPay} still to pay"])

<div class="sheet-body">
    <div class="payers">
        @foreach ($shares as $s)
            <div class="payer {{ $s['open'] ? 'is-due' : '' }}" wire:key="share-{{ $s['id'] }}">
                <div class="payer-tick">
                    <span><b>{{ $s['name'] }}</b> <x-member-tag :label="$s['member']"/>
                        <small>{{ $s['open'] ? 'To pay now' : $s['how'].($s['balance'] > 0 && $s['member'] ? ' · now owes '.Money::format($s['balance']) : '') }}</small></span>
                    <strong>{{ Money::format($s['total']) }}</strong>
                </div>
                @if ($s['open'])
                    <div class="payer-how pay-row">
                        @foreach (['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card'] as $method => $name)
                            <button type="button" class="btn btn-go" wire:click="payShare('{{ $s['id'] }}', '{{ $method }}', {{ $s['total'] }})" wire:loading.attr="disabled" aria-label="{{ $s['name'] }} pays {{ Money::format($s['total']) }} by {{ $name }}">{{ $name }}</button>
                        @endforeach
                    </div>
                    @if ($s['account'])
                        <button type="button" class="link payer-how" wire:click="payShare('{{ $s['id'] }}', 'credit', {{ $s['total'] }})">Put on {{ $s['name'] }}’s account instead</button>
                    @endif
                @else
                    <button type="button" class="link payer-how" wire:click="openBill('{{ $s['id'] }}')">{{ $remote ? 'Send their bill' : 'Print or send their bill' }}</button>
                @endif
            </div>
        @endforeach
    </div>
    @include('livewire.counter.kitchen-box')
</div>

<footer class="sheet-foot">
    @if ($toPay === count($shares))
        <button type="button" class="btn btn-ghost btn-lg btn-block" wire:click="undoSplit" wire:loading.attr="disabled">Undo the split</button>
    @endif
    <button type="button" class="btn {{ $toPay ? 'btn-ghost' : 'btn-go' }} btn-lg btn-block" wire:click="closeSheet">{{ $toPay ? 'Finish later' : 'Done' }}</button>
</footer>
