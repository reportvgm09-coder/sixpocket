<x-layouts.site
    :title="'Privacy notice · '.$club->name"
    :description="'What '.$club->name.' keeps when you book, why, and for how long.'"
    class="page-privacy">
    <div class="shell">
        @include('site.partials.header')

        <main class="page prose">
            <p class="k">Updated 14 December 2026</p>
            <h1 class="page-h">Privacy</h1>

            <p class="lead">
                This notice is from {{ $club->legal_name ?: $club->name }}@if ($club->address), {{ $club->address }}@endif.
                It explains what we keep when you book a table with us, and what you can ask us to do with it.
            </p>

            <h2>What we keep</h2>
            <p>When you book, online or by phone, we keep your <b>name and mobile number</b>, and the booking itself: the table, the date and the time. For online bookings we also note the internet address the booking came from, to stop fake bookings.</p>
            <p>If you give us your mobile number at the counter, we keep it with your name and your visits. If you play on credit, we keep a record of what you owe and pay.</p>
            <p>If you ask for a GST bill in your own or your company's name, the bill shows that name and GSTIN.</p>
            <p>We don't take payment details online. You pay at the club.</p>

            <h2>Why</h2>
            <p>To hold your table, to show your booking to our staff at the counter, and to contact you about that booking, for example if a table has to change. We don't send marketing messages, and we never sell or share your details.</p>

            <h2>How long</h2>
            <p>We keep your name and mobile number for <b>12 months</b> after your last booking or visit. After that they are removed, and only an unnamed record stays. While money is owed, by you or to you, we keep them until it is settled. Bills are kept for as long as tax law requires.</p>

            <h2>Cookies</h2>
            <p>The site uses only the cookies it needs to work, such as one that keeps the booking form secure. There are no advertising or tracking cookies.</p>

            <h2>Your choices</h2>
            <p>You can ask us to show you, correct or delete your details at any time.
                @if ($club->phone || $club->whatsapp)
                    Ask at the counter,
                    @if ($club->phone) call <a href="tel:{{ $club->phone }}">{{ $club->phone }}</a>@endif
                    @if ($club->phone && $club->whatsapp) or @endif
                    @if ($club->whatsapp) message us on <a href="https://wa.me/{{ $club->whatsapp }}">WhatsApp</a>@endif.
                @else
                    Ask at the counter.
                @endif
            </p>

            <a class="again" href="{{ route('home') }}"><svg aria-hidden="true"><use href="#i-back"/></svg>Back to booking</a>
        </main>

        @include('site.partials.footer')
    </div>
</x-layouts.site>
