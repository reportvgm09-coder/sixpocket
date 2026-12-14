@props(['type' => 'error', 'id' => null])
<p @if ($id) id="{{ $id }}" @endif class="note {{ $type }}" role="{{ $type === 'error' ? 'alert' : 'status' }}"><svg aria-hidden="true"><use href="#i-{{ $type === 'error' ? 'alert' : 'ok' }}"/></svg><span>{{ $slot }}</span></p>
