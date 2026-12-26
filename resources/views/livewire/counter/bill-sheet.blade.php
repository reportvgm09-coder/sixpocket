@use('App\Support\Money')
@use('App\Models\Payment')
@php
    $open = $bill->isOpen();
    $gst = array_sum(array_map(fn ($r) => $r['cgst_paise'] + $r['sgst_paise'], $summary['tax_by_rate']));
    $total = $summary['total_paise'];
@endphp
@include('livewire.counter.sheet-head', ['eyebrow' => $open ? 'Bill' : ($bill->isCancelled() ? 'Cancelled' : 'Paid'), 'heading' => $label])

<div class="sheet-body">
    @if ($runningSession)
        <div class="running">
            <div>
                <p class="running-name">{{ $runningSession->station->name }} is still playing</p>
                <p class="running-time" x-data x-text="$store.clock.since({{ $runningSession->started_at->getTimestampMs() }})"></p>
            </div>
            <button type="button" class="btn btn-stop btn-lg" wire:click="stop('{{ $runningSession->id }}')" wire:loading.attr="disabled">
                <svg aria-hidden="true"><use href="#i-stop"/></svg>Stop the clock
            </button>
        </div>
    @endif

    @if ($bill->isCancelled())
        <div class="paid cancelled" role="status">
            <svg aria-hidden="true"><use href="#i-x"/></svg>
            <div>
                <p class="paid-no">{{ $bill->invoice_number }} · Cancelled</p>
                <p class="muted-line">Cancelled {{ $bill->cancelled_at->format('j M, g:i A') }} · {{ $bill->cancel_reason }}</p>
            </div>
        </div>
    @endif

    @if (! $open)
        <div class="paid">
            <svg aria-hidden="true"><use href="#i-ok"/></svg>
            <div>
                <p class="paid-no">{{ $bill->invoice_number }}</p>
                <p class="muted-line">
                    Paid {{ $bill->paid_at->format('g:i A') }} ·
                    {{ $bill->payments->map(fn ($p) => Payment::METHODS[$p->method].' '.Money::format($p->amount_paise))->join(' + ') ?: 'nothing to pay' }}
                </p>
                @if ($bill->buyer_gstin)
                    <p class="muted-line">GST bill to {{ $bill->buyer_name }} · {{ $bill->buyer_gstin }}</p>
                @endif
            </div>
        </div>
    @endif

    @if ($bill->customer)
        <div class="who">
            <p><b>{{ $bill->customer->displayName() }}</b>
                @if ($bill->customer->phone && $bill->customer->name !== \App\Models\Customer::UNNAMED)
                    {{ \App\Support\IndianMobile::display($bill->customer->phone) }}
                @endif
                <small>{{ $customerLine }}</small></p>
            @if ($open)
                <button type="button" class="link" wire:click="removeCustomer">remove</button>
            @endif
        </div>
    @elseif ($open)
        <div class="who-add">
            <input class="inp" wire:model="customerPhone" wire:keydown.enter="saveCustomer" type="tel" inputmode="numeric" autocomplete="off" maxlength="16" placeholder="Mobile number" aria-label="Customer's mobile number">
            <button type="button" class="btn btn-ghost" wire:click="saveCustomer" wire:loading.attr="disabled">Add</button>
        </div>
    @endif

    <ul class="lines">
        @forelse ($summary['lines'] as $line)
            <li class="line {{ $line['running'] ? 'is-running' : '' }}">
                <span class="line-desc">
                    {{ $line['description'] }}
                    @if ($line['qty'] > 1)
                        <small>{{ $line['qty'] }} × {{ Money::format($line['unit_paise']) }}</small>
                    @endif
                    @if ($line['running'])
                        <small>so far</small>
                    @endif
                    @if ($kitchen && isset($kitchen['unsent'][$line['id'] ?? '']))
                        <small class="unsent">● {{ $kitchen['unsent'][$line['id']] }} not sent</small>
                    @elseif ($kitchen && in_array($line['id'] ?? '', $kitchen['sent'], true))
                        <small class="sent">✓ in kitchen</small>
                    @endif
                </span>
                @if ($open && $line['type'] === 'cafe')
                    <button type="button" class="icon-btn" wire:click="removeItem('{{ $line['id'] }}')" aria-label="Remove one {{ $line['description'] }}">
                        <svg aria-hidden="true"><use href="#i-minus"/></svg>
                    </button>
                @endif
                <strong>{{ Money::format($line['amount_paise']) }}</strong>
            </li>
        @empty
            <li class="empty">Nothing on this bill yet. Add café items below.</li>
        @endforelse
    </ul>

    @if ($kitchen && $kitchen['count'])
        <div class="kitchen-box">
            <p><b>{{ $kitchen['count'] }} {{ Str::plural('item', $kitchen['count']) }} not sent to the kitchen</b></p>
            <input class="inp" wire:model="kitchenNote" maxlength="120" placeholder="Note for the kitchen, e.g. less spicy" aria-label="Note for the kitchen">
            <button type="button" class="btn btn-kitchen btn-lg btn-block" wire:click="sendToKitchen" wire:loading.attr="disabled">
                <svg aria-hidden="true"><use href="#i-cup"/></svg>Send to kitchen
            </button>
        </div>
    @endif
    @if ($open && $kitchen && $kitchen['last'])
        <button type="button" class="btn btn-ghost btn-block" wire:click="reprintSlip" wire:loading.attr="disabled">Print kitchen slip again</button>
    @endif

    @if ($summary['lines'])
        <dl class="totals">
            @if ($summary['discount_paise'])
                <div><dt>Subtotal</dt><dd>{{ Money::format($summary['subtotal_paise']) }}</dd></div>
                <div class="disc">
                    <dt>Discount · {{ $bill->discount_reason }}
                        @if ($open)
                            <button type="button" class="link" wire:click="clearDiscount">remove</button>
                        @endif
                    </dt>
                    <dd>-{{ Money::format($summary['discount_paise']) }}</dd>
                </div>
            @endif
            @if ($summary['round_off_paise'])
                <div><dt>Round off</dt><dd>{{ Money::format($summary['round_off_paise']) }}</dd></div>
            @endif
            <div class="grand"><dt>Total <small>incl. GST {{ Money::format($gst) }}</small></dt><dd>{{ Money::format($total) }}</dd></div>
        </dl>
    @endif

    @if ($open)
        @if ($menu->isNotEmpty())
            <section class="menu" aria-label="Café menu">
                @foreach ($menu as $category)
                    <h3>{{ $category->name }}</h3>
                    <div class="menu-grid">
                        @foreach ($category->items as $item)
                            <button type="button" class="item" wire:click="addItem({{ $item->id }})" wire:key="item-{{ $item->id }}">
                                <span>{{ $item->name }}</span>
                                <small>{{ Money::format($item->price_paise) }}</small>
                                <svg aria-hidden="true"><use href="#i-plus"/></svg>
                            </button>
                        @endforeach
                    </div>
                @endforeach
            </section>
        @endif

        @if ($summary['lines'])
            <details wire:ignore.self class="more">
                <summary>Discount</summary>
                <div class="more-body">
                    <div class="seg">
                        <button type="button" class="seg-btn" aria-pressed="{{ $discountType === 'amount' ? 'true' : 'false' }}" wire:click="$set('discountType', 'amount')">₹ off</button>
                        <button type="button" class="seg-btn" aria-pressed="{{ $discountType === 'percent' ? 'true' : 'false' }}" wire:click="$set('discountType', 'percent')">% off</button>
                    </div>
                    <input class="inp" wire:model="discountValue" inputmode="decimal" placeholder="{{ $discountType === 'percent' ? '10' : '50' }}" aria-label="Discount">
                    <input class="inp" wire:model="discountReason" maxlength="80" placeholder="Reason, e.g. regular, birthday" aria-label="Reason for the discount">
                    <button type="button" class="btn btn-ghost" wire:click="discount">Apply discount</button>
                </div>
            </details>

            <details wire:ignore.self class="more" @if ($buyerGstin) open @endif>
                <summary>Business GST bill</summary>
                <div class="more-body">
                    <input class="inp" wire:model="buyerGstin" maxlength="15" autocapitalize="characters" placeholder="Buyer GSTIN" aria-label="Buyer GSTIN">
                    <input class="inp" wire:model="buyerName" maxlength="80" placeholder="Business name" aria-label="Buyer business name">
                </div>
            </details>
        @endif
    @endif
</div>

@if ($open)
    <footer class="sheet-foot">
        @if ($runningSession)
            <p class="foot-note">Stop the clock to take payment.</p>
        @elseif (! $summary['lines'])
            <button type="button" class="btn btn-ghost btn-lg btn-block" wire:click="discardBill">Discard empty bill</button>
        @elseif ($total === 0)
            <button type="button" class="btn btn-go btn-lg btn-block" wire:click="pay('cash', 0)" wire:loading.attr="disabled">Close bill · ₹0</button>
        @else
            @if ($creditRefusal)
                <div class="clash" role="alert">
                    <p><svg aria-hidden="true"><use href="#i-alert"/></svg>{{ $creditRefusal['message'] }}</p>
                    <button type="button" class="btn btn-ghost btn-block" wire:click="payAnyway" wire:loading.attr="disabled">Allow anyway</button>
                </div>
            @endif
            @if ($kitchen && $kitchen['count'])
                <p class="foot-note unsent">{{ $kitchen['count'] }} {{ Str::plural('item', $kitchen['count']) }} not sent to the kitchen</p>
            @endif
            <p class="foot-label">Paid in full by</p>
            <div class="pay">
                @foreach (Payment::METHODS as $method => $name)
                    <button type="button" class="btn btn-pay" wire:click="pay('{{ $method }}', {{ $total }})" wire:loading.attr="disabled">
                        {{ $name }}<small>{{ Money::format($total) }}</small>
                    </button>
                @endforeach
            </div>
            <details wire:ignore.self class="more split">
                <summary>Split between two</summary>
                <div class="more-body split-body">
                    @foreach (Payment::METHODS as $method => $name)
                        <label class="split-field"><span>{{ $name }} ₹</span><input class="inp" wire:model="split.{{ $method }}" inputmode="decimal" placeholder="0"></label>
                    @endforeach
                    <button type="button" class="btn btn-go" wire:click="pay" wire:loading.attr="disabled">Take split payment</button>
                </div>
            </details>
        @endif
    </footer>
@else
    <footer class="sheet-foot">
        <div class="sheet-foot-2">
            @if (App\Support\Mode::isHub())
                <button type="button" class="btn btn-ghost btn-lg" wire:click="printBill" wire:loading.attr="disabled">
                    <svg aria-hidden="true"><use href="#i-print"/></svg>Print
                </button>
            @else
                <a class="btn btn-ghost btn-lg" href="{{ $bill->invoiceUrl() }}?print=1" target="_blank" rel="noopener">
                    <svg aria-hidden="true"><use href="#i-receipt"/></svg>Print
                </a>
            @endif
            <a class="btn btn-wa btn-lg" href="{{ $bill->whatsappUrl() }}" target="_blank" rel="noopener noreferrer">WhatsApp</a>
        </div>
        @if ($kitchen && $kitchen['last'])
            <button type="button" class="btn btn-ghost btn-block" wire:click="reprintSlip" wire:loading.attr="disabled">Print kitchen slip again</button>
        @endif
        <button type="button" class="btn btn-go btn-lg btn-block" wire:click="closeSheet">Done</button>
        @if ($owner && $bill->status === \App\Models\Bill::PAID)
            <details wire:ignore.self class="more cancel-bill">
                <summary>Cancel bill</summary>
                <div class="more-body">
                    <p class="muted-line">The bill keeps its number and drops out of takings. Cash isn't changed: if you give money back, record it with Pay out cash.</p>
                    <input class="inp" wire:model="cancelBillReason" maxlength="120" placeholder="Why is it cancelled?" aria-label="Why is it cancelled?">
                    <button type="button" class="btn btn-stop" wire:click="cancelPaidBill" wire:loading.attr="disabled">Cancel bill {{ $bill->invoice_number }}</button>
                </div>
            </details>
        @endif
    </footer>
@endif
