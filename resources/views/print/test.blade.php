<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Test print</title>
    @include('print.style')
</head>
<body>
    <p class="kitchen c">Test print</p>
    <p class="place c">{{ $for }}</p>
    <hr>
    <p class="c">|&lt;— this line should reach both edges —&gt;|</p>
    <p class="c">₹1,234.50 · चाय · {{ now()->format('j M Y, g:i A') }}</p>
    <hr>
</body>
</html>
