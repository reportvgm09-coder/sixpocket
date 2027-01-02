@use('App\Support\Money')
@use('App\Support\IndianMobile')
@use('App\Models\CreditEntry')
@use('App\Filament\Resources\Bills\BillResource')
<x-filament-panels::page>
    <div class="sp-cards">
        <div class="sp-card sp-card-lead">
            <p class="sp-card-label">{{ $balance < 0 ? 'The club owes them' : 'Owes' }}</p>
            <p class="sp-card-figure">{{ Money::format(abs($balance)) }}</p>
            <p class="sp-card-note">{{ $limit === null ? 'Not a member: pays each time' : 'Can owe up to '.Money::format($limit) }}</p>
        </div>
    </div>
    <p class="sp-note">
        {{ $customer->phone ? IndianMobile::display($customer->phone) : 'No number' }}
        @if ($membership)
            · {{ $label }} since {{ $membership->created_at->format('j M Y') }}
            @if ($membership->code_hash === null)
                · No login code yet
            @endif
        @endif
        @if ($customer->messages_stopped_at)
            · Messages stopped
        @endif
        @if ($customer->no_shows)
            · {{ $customer->no_shows }} {{ Str::plural('no-show', $customer->no_shows) }}
        @endif
    </p>

    <x-filament::section>
        <x-slot name="heading">Account</x-slot>
        @if ($entries->isEmpty())
            <p class="sp-note">Nothing on their account.</p>
        @else
            <div class="sp-table-wrap">
                <table class="sp-table">
                    <thead><tr><th>When</th><th>What</th><th>Amount</th><th>By</th></tr></thead>
                    <tbody>
                        @foreach ($entries as $entry)
                            <tr>
                                <td>{{ $entry->created_at->format('j M Y, g:i A') }}</td>
                                <td>
                                    {{ match ($entry->type) {
                                        CreditEntry::CHARGE => 'On credit',
                                        CreditEntry::REPAYMENT => 'Paid · '.CreditEntry::METHODS[$entry->method].($entry->source === CreditEntry::PANEL ? ' (to the owner)' : ''),
                                        CreditEntry::WRITE_OFF => 'Written off · '.$entry->note,
                                        CreditEntry::CANCEL => 'Bill cancelled',
                                        default => 'Refunded',
                                    } }}
                                    @if ($entry->bill?->invoice_number)
                                        <small>{{ $entry->bill->invoice_number }}</small>
                                    @endif
                                </td>
                                <td>{{ $entry->amount_paise > 0 ? '+' : '−' }}{{ Money::format(abs($entry->amount_paise)) }}</td>
                                <td>{{ $entry->user?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Bills</x-slot>
        @if ($bills->isEmpty())
            <p class="sp-note">No bills yet.</p>
        @else
            <div class="sp-table-wrap">
                <table class="sp-table">
                    <thead><tr><th>Bill</th><th>Opened</th><th>Status</th><th>Total</th></tr></thead>
                    <tbody>
                        @foreach ($bills as $bill)
                            <tr>
                                <td><a class="sp-link" href="{{ BillResource::getUrl('view', ['record' => $bill]) }}">{{ $bill->invoice_number ?? 'Open bill' }}</a></td>
                                <td>{{ $bill->created_at->format('j M Y') }}</td>
                                <td>{{ BillResource::STATUSES[$bill->status] ?? $bill->status }}</td>
                                <td>{{ $bill->status === \App\Models\Bill::OPEN ? '—' : Money::format($bill->total_paise) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    @if ($games->isNotEmpty())
        <x-filament::section>
            <x-slot name="heading">Games</x-slot>
            <div class="sp-table-wrap">
                <table class="sp-table">
                    <thead><tr><th>Day</th><th>Table</th><th>Players</th></tr></thead>
                    <tbody>
                        @foreach ($games as $game)
                            <tr><td>{{ $game->started_at->format('j M Y') }}</td><td>{{ $game->station->name }}</td><td>{{ $game->playersLabel() }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
