@use('App\Filament\Pages\Messages')
@use('App\Filament\Resources\Bookings\BookingResource')
@php($failures = $this->failures())
<div style="display: grid; gap: 1.5rem;">
    <x-filament::section>
        <x-slot name="heading">Sent in {{ now()->format('F') }}</x-slot>
        <dl class="sp-dl">
            @foreach ($this->counts() as $kind => $n)
                <dt>{{ Messages::KINDS[$kind] }}</dt><dd>{{ $n }}</dd>
            @endforeach
        </dl>
        <p class="sp-small" style="margin-top: 0.5rem;">Members’ login codes aren’t counted here. Meta’s own bill has everything.</p>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Didn’t go</x-slot>
        @if ($failures->isEmpty())
            <p class="sp-small">Nothing has failed.</p>
        @else
            <div class="sp-table-wrap">
                <table class="sp-table">
                    <thead><tr><th>When</th><th>Message</th><th>Booking</th><th>Why</th></tr></thead>
                    <tbody>
                        @foreach ($failures as $m)
                            <tr>
                                <td>{{ $m->sent_at->format('j M, g:i A') }}</td>
                                <td>{{ Messages::KINDS[$m->kind] ?? $m->kind }}</td>
                                <td>@if ($m->booking)<a href="{{ BookingResource::getUrl('view', ['record' => $m->booking]) }}" style="text-decoration: underline;">{{ $m->booking->code }}</a>@else — @endif</td>
                                <td>{{ $m->reason }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</div>
