<x-layouts.site
    :title="$club->name.' · Snooker, pool & PS5 · Book online'"
    :description="'Book a snooker table, pool table or PS5 at '.$club->name.'. See what\'s free right now, book in three taps, and pay at the club.'"
    class="page-home">
    <x-slot:head>
        <script type="application/ld+json">{!! $jsonLd !!}</script>
        <noscript><style>.map, .filters { display: none; }</style></noscript>
        @vite('resources/js/site.js')
    </x-slot:head>

    <div class="shell home">
        @include('site.partials.header')

        <main>
            <section class="hero">
                @if ($paused)
                    <p class="live shut"><i></i>Live view paused · call to check</p>
                @elseif ($open)
                    <p class="live"><i></i>Live · <b>{{ $free }} of {{ $cards->count() }}</b> free</p>
                @else
                    <p class="live shut"><i></i>Closed now · book ahead</p>
                @endif
                <h1>See what's free.<br><em>Grab it.</em></h1>
                <p class="sub">Snooker, pool and PS5 club. Pay after you play.</p>
            </section>

            <div class="filters" id="filters" role="group" aria-label="Show on the map">
                <button type="button" class="on" data-f="all" aria-pressed="true">All @if ($open && ! $paused)<span>{{ $free }} free</span>@endif</button>
                @foreach ($games as $game)
                    <button type="button" data-f="{{ $game['game'] }}" aria-pressed="false">{{ $game['label'] }} @if ($open && ! $paused)<span>{{ $game['free'] }} free</span>@endif</button>
                @endforeach
            </div>

            <div class="map" id="map" aria-hidden="true">
                <div class="map-wrap"><div class="floor" id="floor"><div class="f-edge"></div><div class="f-edge r"></div></div></div>
                <div class="ovl" id="ovl"></div>
                <p class="map-hint">Tap a table to book it · drag to look around</p>
            </div>

            @include('site.partials.cards')
            <p class="incl">@isset($rates['ps5']['double'])PS5 for 2 players {{ \App\Support\Money::format($rates['ps5']['double']) }}/hr · @endisset Prices include GST</p>

            <noscript>
                <p class="nojs">
                    Call or WhatsApp to book.
                    @if ($club->phone)<a href="tel:{{ $club->phone }}">Call {{ $club->phone }}</a>@endif
                    @if ($club->whatsapp)<a href="https://wa.me/{{ $club->whatsapp }}">WhatsApp us</a>@endif
                </p>
            </noscript>

            @include('site.partials.cafe')
            @include('site.partials.visit')
        </main>

        @include('site.partials.footer')
    </div>

    <div class="dock" id="book">
        <div class="in">
            <p class="s"><b>From {{ $from }}/hr</b>Pay at the club</p>
            <a class="btn btn-pink" id="dockBtn" href="#visit">Book a table <svg width="18" height="18" aria-hidden="true"><use href="#i-arrow"/></svg></a>
        </div>
    </div>

    @include('site.partials.sheet')

    <script type="application/json" id="sp-data">{!! $data !!}</script>
</x-layouts.site>
