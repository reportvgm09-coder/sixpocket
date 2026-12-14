@props(['title', 'heading'])
@php($user = auth()->user())
<x-layouts.auth :title="$title">
    <x-slot:aside>
        <form method="POST" action="/logout">
            @csrf
            <button type="submit" class="chip">Sign out</button>
        </form>
    </x-slot:aside>

    <p class="eyebrow" style="margin-top:28px">Signed in as {{ $user->name }}</p>
    <h1>{{ $heading }}</h1>
    <div class="panel">
        {{ $slot }}
    </div>
</x-layouts.auth>
