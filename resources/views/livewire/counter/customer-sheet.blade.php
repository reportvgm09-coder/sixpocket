@use('App\Support\Money')
@use('App\Support\IndianMobile')
@use('App\Models\CreditEntry')
@include('livewire.counter.sheet-head', ['eyebrow' => 'Customer', 'heading' => $customer->displayName()])

<div class="sheet-body">
    <p class="muted-line">
        {{ $customer->phone ? IndianMobile::display($customer->phone) : 'No number' }}
        · {{ $visits }} {{ Str::plural('visit', $visits) }}{{ $visitWindow }}
        @if ($lastVisit)
            · last {{ $lastVisit->format('j M') }}
        @endif
        · spent {{ Money::format($spent) }}
        @if ($customer->no_shows)
            · {{ $customer->no_shows }} {{ Str::plural('no-show', $customer->no_shows) }}
        @endif
    </p>

    @if ($membership)
        <p class="muted-line"><x-member-tag :label="$customer->memberLabel($membership->club_id)"/> since {{ $membership->created_at->format('j M Y') }}</p>
        @if ($memberCode)
            <section class="cash-sum" aria-label="Login code" role="status">
                <p class="cash-expected"><span>Their login code</span><strong class="login-code">{{ $memberCode }}</strong></p>
                <p class="muted-line">Give it to them now: it won’t be shown again. They sign in on the website with their mobile number and this code.@if (App\Support\Mode::isHub()) It works there once this PC has been online.@endif</p>
            </section>
        @elseif ($membership->code_hash === null)
            <p class="muted-line">No login code yet.</p>
            <button type="button" class="btn btn-ghost btn-block" wire:click="newLoginCode" wire:loading.attr="disabled">Give login code</button>
        @else
            <button type="button" class="btn btn-ghost btn-block" wire:click="newLoginCode" wire:confirm="Give {{ $customer->displayName() }} a new login code? The old one stops working, and they’re signed out on every phone." wire:loading.attr="disabled">New login code</button>
        @endif
    @elseif ($customer->phone)
        <fieldset class="group">
            <legend>Membership</legend>
            @if ($customer->name === App\Models\Customer::UNNAMED)
                <input class="inp" wire:model="memberName" autocomplete="off" maxlength="40" placeholder="Their name" aria-label="Their name">
            @endif
            <button type="button" class="btn btn-ghost btn-block" wire:click="makeMember" wire:loading.attr="disabled">Make member</button>
            <p class="muted-line">They get a code to sign in on the website and book without typing.</p>
        </fieldset>
    @endif

    <section class="cash-sum" aria-label="Account">
        <p class="cash-expected">
            @if ($balance > 0)
                <span>Owes</span><strong>{{ Money::format($balance) }}</strong>
            @elseif ($balance < 0)
                <span>The club owes them</span><strong>{{ Money::format(-$balance) }}</strong>
            @else
                <span>Nothing owed</span><strong>{{ Money::format(0) }}</strong>
            @endif
        </p>
        <p class="muted-line">{{ $limit === null ? 'Not a member: pays each time' : 'Can owe up to '.Money::format($limit) }}</p>
    </section>

    @if ($entries->isNotEmpty())
        <fieldset class="group">
            <legend>Last entries</legend>
            <ul class="cash-outs">
                @foreach ($entries as $entry)
                    <li wire:key="entry-{{ $entry->id }}">
                        <span class="t">{{ $entry->created_at->format('j M') }}</span>
                        <span class="what"><b>{{ match ($entry->type) {
                            CreditEntry::CHARGE => 'On credit',
                            CreditEntry::REPAYMENT => 'Paid · '.CreditEntry::METHODS[$entry->method],
                            CreditEntry::WRITE_OFF => 'Written off',
                            CreditEntry::CANCEL => 'Bill cancelled',
                            default => 'Refunded',
                        } }}</b></span>
                        <strong>{{ $entry->amount_paise > 0 ? '+' : '−' }}{{ Money::format(abs($entry->amount_paise)) }}</strong>
                        @if ($undoableEntry($entry))
                            <button type="button" class="btn btn-ghost btn-sm" wire:click="undoRepayment('{{ $entry->id }}')" wire:loading.attr="disabled">Undo</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </fieldset>
    @endif
</div>

@if ($balance > 0)
    <footer class="sheet-foot">
        <label class="field">
            <span>Take payment (₹)</span>
            <input class="inp" wire:model="repayRupees" inputmode="decimal" autocomplete="off" placeholder="{{ intdiv($balance, 100) }}" aria-label="Amount paid in rupees">
        </label>
        <div class="pay">
            @foreach (CreditEntry::METHODS as $method => $name)
                <button type="button" class="btn btn-pay" wire:click="takePayment('{{ $method }}')" wire:loading.attr="disabled">{{ $name }}</button>
            @endforeach
        </div>
    </footer>
@endif
