@use('App\Support\Money')
@php
    $n = $paying->count();
    $total = $summary['total_paise'];
    $what = implode(' + ', array_filter(['Table '.Money::format($timePaise), $summary['subtotal_paise'] > $timePaise ? 'café '.Money::format($summary['subtotal_paise'] - $timePaise) : null]))
        .($summary['discount_paise'] ? ' - '.Money::format($summary['discount_paise']).' off' : '');
@endphp
@include('livewire.counter.sheet-head', ['eyebrow' => $label.' · closed', 'heading' => 'Who pays?'])

<div class="sheet-body">
    <p class="grand-line"><span>{{ $what }}</span><strong>{{ Money::format($total) }}</strong></p>

    <div class="payers">
        @foreach ($rows as $r)
            <div class="payer {{ $r['share'] !== null ? 'is-on' : '' }}" wire:key="payer-{{ $r['id'] }}">
                <button type="button" class="payer-tick" role="checkbox" aria-checked="{{ $r['share'] !== null || in_array($r['id'], $payers, true) ? 'true' : 'false' }}" wire:click="togglePayer('{{ $r['id'] }}')">
                    <i class="tick" aria-hidden="true"></i>
                    <span><b>{{ $r['name'] }}</b> <x-member-tag :label="$r['member']"/>@if ($r['team'])<small>Team {{ $r['team'] }}</small>@endif</span>
                    <strong>{{ $r['share'] === null ? '—' : Money::format($r['share']) }}</strong>
                </button>
                @if (in_array($r['id'], $payers, true))
                    @if ($r['account'] === 'never')
                        <small class="payer-how">Pays now</small>
                    @elseif ($r['account'] === 'over')
                        <small class="payer-how">Over the limit: pays now</small>
                    @else
                        <span class="payer-how seg">
                            <button type="button" class="seg-btn" aria-pressed="{{ $r['account'] === 'account' ? 'true' : 'false' }}" @if ($r['account'] !== 'account') wire:click="togglePaysNow('{{ $r['id'] }}')" @endif>On account</button>
                            <button type="button" class="seg-btn" aria-pressed="{{ $r['account'] === 'now' ? 'true' : 'false' }}" @if ($r['account'] !== 'now') wire:click="togglePaysNow('{{ $r['id'] }}')" @endif>Pays now</button>
                        </span>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
    <p class="muted-line">{{ array_filter($lineFor) && $n > 1 ? 'Each pays for their own café items, and the rest is shared equally.' : 'Ticked players share it equally.' }} Tick one and they pay it all.</p>

    @if ($cafe && $n > 1)
        <details wire:ignore.self class="more" @if (array_filter($lineFor)) open @endif>
            <summary>Who had which café item</summary>
            <div class="more-body">
                @foreach ($cafe as $line)
                    <label class="field" wire:key="for-{{ $line['id'] }}">
                        <span>{{ $line['description'] }}{{ $line['qty'] > 1 ? ' × '.$line['qty'] : '' }} · {{ Money::format($line['amount_paise']) }}</span>
                        <select class="inp" wire:model.live="lineFor.{{ $line['id'] }}">
                            <option value="">Shared</option>
                            @foreach ($paying as $p)
                                <option value="{{ $p->id }}">{{ $names[$p->id] }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </div>
        </details>
    @endif

    @include('livewire.counter.kitchen-box')
    <button type="button" class="btn btn-ghost btn-block" wire:click="editBill">Café items and discount</button>
</div>

<footer class="sheet-foot">
    @if ($problem)
        <p class="foot-note unsent" role="alert">{{ $problem }}</p>
    @elseif ($n === 0)
        <p class="foot-note">Choose who pays.</p>
    @else
        <button type="button" class="btn btn-go btn-lg btn-block" wire:click="confirmWhoPays({{ $total }})" wire:loading.attr="disabled">
            {{ $n === 1 ? $paying[0]->name().' pays '.Money::format($total) : "Split between {$n}" }}
        </button>
    @endif
</footer>
