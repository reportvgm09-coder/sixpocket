<footer class="foot">
    <a class="brand" href="{{ route('home') }}" aria-label="{{ $club->name ?? 'The Six Pocket' }}, home">
        <svg aria-hidden="true"><use href="#flag"/></svg>
        <span class="word"><small>The</small>Six Pocket</span>
    </a>
    <nav>
        <a href="{{ route('menu') }}">Café menu</a>
        <a href="{{ route('privacy') }}">Privacy</a>
    </nav>
</footer>
