@props(['item', 'size' => 300])
@php($url = \App\Support\MenuPhoto::url($item))
@if ($url)
    <img {{ $attributes->class('ph') }} src="{{ $url }}" alt="" width="{{ $size }}" height="{{ $size }}" loading="lazy" decoding="async">
@else
    <div {{ $attributes->class(['ph', 'ph-'.($item->id % 4)]) }} aria-hidden="true"><span>{{ mb_substr($item->name, 0, 1) }}</span></div>
@endif
