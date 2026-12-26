@props(['label'])
@if ($label)<b class="tag {{ $label === 'Exclusive' ? 'tag-exclusive' : 'tag-member' }}">{{ $label }}</b>@endif
