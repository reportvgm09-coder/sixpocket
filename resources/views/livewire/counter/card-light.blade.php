{{-- One station's lamp or TV: $light from ManagesLights, $playing, and for a free table the $idle text. --}}
@php($noun = $light['noun'])
@if ($light['warning'])
    <p class="flag"><svg aria-hidden="true"><use href="#i-alert"/></svg>{{ $noun }} isn't answering. Use the bypass switch.</p>
@endif
@if ($playing)
    @unless ($light['warning'])
        <p class="card-light"><span><svg aria-hidden="true"><use href="#i-bulb"/></svg>{{ $noun }} {{ $light['on'] ? 'on' : 'switching on' }}</span></p>
    @endunless
@else
    <p class="card-light {{ isset($idle) ? 'is-idle' : '' }}">
        <span>{{ $light['hand_until'] ? "{$noun} on by hand · off at ".$light['hand_until']->format('g:i A') : ($idle ?? "{$noun} off") }}</span>
        @if ($light['hand_until'])
            <button type="button" class="btn btn-ghost btn-sm" wire:click="lightOff({{ $id }})" wire:loading.attr="disabled" aria-label="{{ $noun }} off, {{ $name }}">{{ $noun }} off</button>
        @else
            <button type="button" class="btn btn-ghost btn-sm" wire:click="lightOn({{ $id }})" wire:loading.attr="disabled" aria-label="{{ $noun }} on, {{ $name }}">{{ $noun }} on</button>
        @endif
    </p>
@endif
