{{-- The top bar on every customer page. $status is the opening-hours pill, when the page shows one. --}}
<header class="topbar">
    <a class="brand" href="{{ route('home') }}" aria-label="{{ $club->name ?? 'The Six Pocket' }}, home">
        <svg aria-hidden="true"><use href="#flag"/></svg>
        <span class="word"><small>The</small>Six Pocket</span>
    </a>
    <div class="top-r">
        @if (! empty($status))
            <span class="open @unless ($status === 'Open now') shut @endunless"><i></i>{{ $status }}</span>
        @endif
        <details class="nav">
            <summary aria-label="Menu"><svg width="20" height="20" aria-hidden="true"><use href="#i-menu"/></svg></summary>
            <nav>
                <a href="{{ route('home') }}#book">Book a table</a>
                <a href="{{ route('menu') }}">Café menu</a>
                <a href="{{ route('home') }}#visit">Visit</a>
                <a href="{{ route('privacy') }}">Privacy</a>
                @if (App\Members\CurrentMember::get(request()))
                    <a href="{{ route('member.account') }}">My account</a>
                    <form method="POST" action="{{ route('member.logout') }}">
                        @csrf
                        <button type="submit">Sign out</button>
                    </form>
                @else
                    <a href="{{ route('member.login') }}">Member login</a>
                @endif
                <a class="staff" href="{{ route('login') }}">Admin / Staff login</a>
            </nav>
        </details>
    </div>
</header>
