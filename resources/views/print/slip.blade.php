<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Kitchen slip {{ $slip->number }}</title>
    @include('print.style')
</head>
<body>
    @if ($copy)
        <p class="stamp c">COPY</p>
    @endif
    @if ($slip->kind === App\Models\KitchenSlip::CANCEL)
        <p class="stamp c">CANCEL</p>
    @endif
    <p class="kitchen c">KITCHEN · {{ $slip->number }}</p>
    <p class="place c">{{ $slip->place }}</p>
    <hr>
    <ul class="items">
        @foreach ($slip->items as $item)
            <li>{{ $item['qty'] }} × {{ $item['name'] }}</li>
        @endforeach
    </ul>
    @if ($slip->note)
        <p class="note">Note: {{ $slip->note }}</p>
    @endif
    <hr>
    <p>{{ $slip->created_at->format('g:i A') }}@if ($slip->user) · {{ $slip->user->name }}@endif</p>
</body>
</html>
