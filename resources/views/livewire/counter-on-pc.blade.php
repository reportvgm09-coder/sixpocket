<div class="ctr ctr-elsewhere">
    <header class="ctr-top">
        <a class="brand" href="{{ route('counter') }}" aria-label="The Six Pocket counter">
            <svg aria-hidden="true"><use href="#flag"/></svg>
            <span class="word"><small>The</small>Six Pocket</span>
        </a>
        <nav class="ctr-nav" aria-label="Counter">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="tb tb-quiet">Sign out</button>
            </form>
        </nav>
    </header>

    <main class="elsewhere">
        <svg aria-hidden="true"><use href="#i-lock"/></svg>
        <h1>The counter for {{ $club->name }} runs on the club PC.</h1>
        <p>Start tables, take payments and book callers there. This page can't see the floor.</p>
    </main>
</div>
