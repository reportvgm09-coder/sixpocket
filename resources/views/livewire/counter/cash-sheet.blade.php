@use('App\Support\Money')
@include('livewire.counter.sheet-head', ['eyebrow' => 'Cash', 'heading' => 'Cash in the drawer'])

<div class="sheet-body">
    <section class="cash-sum" aria-label="What should be in the drawer">
        <p class="muted-line">
            {{ $sinceText }}:
            @if ($drawer['since'])
                float {{ Money::format($drawer['float_paise']) }} +
            @endif
            cash taken {{ Money::format($drawer['cash_in_paise']) }}
            − paid out {{ Money::format($drawer['paid_out_paise']) }}
        </p>
        @foreach ($drawer['website_cash'] as $name => $paise)
            <p class="muted-line">Of this, {{ Money::format($paise) }} was taken on the website by {{ $name }}</p>
        @endforeach
        @if ($drawer['repaid_paise'])
            <p class="muted-line">+ Credit repaid in cash {{ Money::format($drawer['repaid_paise']) }}</p>
        @endif
        <p class="cash-expected"><span>Should be in the drawer</span><strong>{{ Money::format($drawer['expected_paise']) }}</strong></p>
    </section>

    @if ($drawer['paid_outs']->isNotEmpty())
        <fieldset class="group">
            <legend>Paid out</legend>
            <ul class="cash-outs">
                @foreach ($drawer['paid_outs'] as $out)
                    <li wire:key="out-{{ $out->id }}">
                        <span class="t">{{ $out->created_at->format('g:i A') }}</span>
                        <span class="what"><b>{{ $out->category?->name }}</b>{{ $out->note }}</span>
                        <strong>{{ Money::format($out->amount_paise) }}</strong>
                        @if ($undoable($out))
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="undoPayOut('{{ $out->id }}')" wire:loading.attr="disabled">Undo</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </fieldset>
    @endif

    @if ($cashStep === 'payout')
        <fieldset class="group">
            <legend>Pay out cash</legend>
            <label class="field">
                <span>Amount (₹)</span>
                <input class="inp" wire:model="payOutRupees" inputmode="decimal" autocomplete="off" placeholder="200" aria-label="Amount in rupees">
            </label>
            <div class="seg seg-wrap" role="group" aria-label="What for">
                @foreach ($categories as $category)
                    <button type="button" class="seg-btn" aria-pressed="{{ (string) $payOutCategory === (string) $category->id ? 'true' : 'false' }}" wire:click="$set('payOutCategory', {{ $category->id }})">{{ $category->name }}</button>
                @endforeach
            </div>
            <label class="field">
                <span>What for</span>
                <input class="inp" wire:model="payOutNote" maxlength="200" placeholder="Milk and bread" aria-label="What the cash was for">
            </label>
        </fieldset>
    @elseif ($cashStep === 'count')
        <fieldset class="group" x-data="{ counted: @entangle('countedRupees'), left: @entangle('leftRupees') }">
            <legend>Count the cash</legend>
            <label class="field">
                <span>Cash counted (₹)</span>
                <input class="inp" wire:model="countedRupees" x-model="counted" inputmode="decimal" autocomplete="off" placeholder="{{ intdiv($drawer['expected_paise'], 100) }}" aria-label="Cash counted in rupees">
            </label>
            <label class="field">
                <span>Left in the drawer for the next shift (₹)</span>
                <input class="inp" wire:model="leftRupees" x-model="left" inputmode="decimal" autocomplete="off" placeholder="2000" aria-label="Cash left in the drawer in rupees">
            </label>
            <p class="muted-line" x-show="counted !== '' && left !== '' && !isNaN(counted - left)" x-cloak>
                Handed over: ₹<span x-text="(Math.round((counted - left) * 100) / 100).toLocaleString('en-IN')"></span>
            </p>
            <label class="field">
                <span>Note</span>
                <input class="inp" wire:model="countNote" maxlength="200" placeholder="Optional" aria-label="Note">
            </label>
        </fieldset>
    @endif
</div>

<footer class="sheet-foot sheet-foot-2">
    @if ($cashStep === 'payout')
        <button type="button" class="btn btn-ghost btn-lg" wire:click="$set('cashStep', null)">Back</button>
        <button type="button" class="btn btn-go btn-lg" wire:click="payOut" wire:loading.attr="disabled">Pay out</button>
    @elseif ($cashStep === 'count')
        <button type="button" class="btn btn-ghost btn-lg" wire:click="$set('cashStep', null)">Back</button>
        <button type="button" class="btn btn-go btn-lg" wire:click="countCash" wire:loading.attr="disabled">Save count</button>
    @else
        <button type="button" class="btn btn-ghost btn-lg" wire:click="$set('cashStep', 'payout')">Pay out cash</button>
        <button type="button" class="btn btn-go btn-lg" wire:click="$set('cashStep', 'count')">Count the cash</button>
    @endif
</footer>
