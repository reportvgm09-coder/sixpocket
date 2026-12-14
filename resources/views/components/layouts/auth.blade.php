@props(['title'])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#08080A">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · The Six Pocket</title>
    @vite(['resources/css/app.css', 'resources/js/auth.js'])
</head>
<body>
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <symbol id="flag" viewBox="0 0 128 56"><g transform="translate(18 0) skewX(-18)" fill="currentColor"><rect x="27" y="0" width="27" height="18.6"/><rect x="81" y="0" width="27" height="18.6"/><rect x="0" y="18.6" width="27" height="18.8"/><rect x="54" y="18.6" width="27" height="18.8"/><rect x="27" y="37.4" width="27" height="18.6"/><rect x="81" y="37.4" width="27" height="18.6"/></g></symbol>
        <symbol id="i-arrow" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 6l6 6-6 6"/></symbol>
        <symbol id="i-back" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M19 12H5M11 6l-6 6 6 6"/></symbol>
        <symbol id="i-shield" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6l-7-3Z"/><path d="m9 12 2 2 4-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 7.5v5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><circle cx="12" cy="16.5" r="1.3" fill="currentColor"/></symbol>
        <symbol id="i-ok" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="m8 12.5 2.8 2.8L16.5 9.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    </svg>

    <div class="auth">
        <header class="auth-top">
            <a class="brand" href="/" aria-label="The Six Pocket, home">
                <svg aria-hidden="true"><use href="#flag"/></svg>
                <span class="word"><small>The</small>Six Pocket</span>
            </a>
            {{ $aside ?? '' }}
        </header>

        <main class="auth-main">
            {{ $slot }}
        </main>
    </div>
</body>
</html>
