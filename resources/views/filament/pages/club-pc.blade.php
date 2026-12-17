@php
    $plural = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
@endphp
<x-filament-panels::page>
    @if ($pairingCode)
        <x-filament::section>
            <x-slot name="heading">Pairing code</x-slot>
            <p style="font-size: 2.25rem; font-weight: 800; letter-spacing: 0.12em; font-variant-numeric: tabular-nums;" data-pairing-code>{{ $pairingCode }}</p>
            <p class="fi-section-header-description">
                Valid for {{ config('sixpocket.hub.pairing_code_minutes') }} minutes (until {{ $codeValidUntil }}).
                On the club PC, type it into the counter app and press <b>Connect</b>.
            </p>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">Status</x-slot>
        @if ($hub)
            <dl style="display: grid; grid-template-columns: max-content 1fr; gap: 0.6rem 1.25rem;">
                <dt>PC</dt>
                <dd><b>{{ $hub->name }}</b>@if ($hub->app_version) · app {{ $hub->app_version }}@endif</dd>
                <dt>Last in touch</dt>
                <dd>
                    @if ($hub->last_seen_at)
                        <x-filament::badge :color="$inTouch ? 'success' : 'warning'" style="display: inline-flex;">
                            {{ $inTouch ? 'Online' : 'Not in touch' }}
                        </x-filament::badge>
                        {{ $hub->last_seen_at->diffForHumans() }} ({{ $hub->last_seen_at->format('j M, g:i A') }})
                    @else
                        Not yet
                    @endif
                </dd>
                <dt>From the PC</dt>
                <dd>{{ $hub->pending > 0 ? $plural($hub->pending, 'change', 'changes').' waiting to send' : 'Everything sent' }}</dd>
                <dt>To the PC</dt>
                <dd>{{ $waiting > 0 ? $plural($waiting, 'change', 'changes').' waiting for the PC' : 'Up to date' }}</dd>
                <dt>Paired</dt>
                <dd>{{ $hub->created_at->format('j M Y') }}</dd>
            </dl>
            @unless ($inTouch)
                <p class="fi-section-header-description" style="margin-top: 1rem;">
                    While the PC is out of touch, today's online bookings are paused and the website says "Call to book".
                    Bookings for later days carry on.
                </p>
            @endunless
        @else
            <p><b>No club PC is paired.</b> The counter runs on this website at <a href="/counter" style="text-decoration: underline;">/counter</a>.</p>
        @endif
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Set up a club PC</x-slot>
        <ol style="list-style: decimal; padding-left: 1.25rem; display: grid; gap: 0.5rem;">
            <li>On the Windows PC at the counter, download the counter app from the
                <a href="{{ $releases }}" target="_blank" rel="noopener" style="text-decoration: underline;">latest release</a>
                (<i>The Six Pocket counter-x.y.z-setup.exe</i>) and run it. If Windows says it protected your PC, click
                <b>More info</b>, then <b>Run anyway</b>.</li>
            <li>Press <b>Pair the club PC</b> above to get a code.</li>
            <li>On the PC, check the website address, type the code and press <b>Connect</b>. Staff then sign in with their own mobile number and password.</li>
        </ol>
        <p class="fi-section-header-description" style="margin-top: 1rem;">
            Pairing a new PC cuts the old one off. Before pairing, close any running table or open bill on the website's counter.
            The full guide is in the project's <i>docs/club-pc-setup.md</i>.
        </p>
    </x-filament::section>
</x-filament-panels::page>
