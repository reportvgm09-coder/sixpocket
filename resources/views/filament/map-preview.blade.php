{{-- The floor map with the table being edited in pink (admin design, 9.4). --}}
@php
    $w = max(320, ...array_map(fn ($s) => $s['x'] + $s['w'] + 10, $stations));
    $h = max(400, ...array_map(fn ($s) => $s['y'] + $s['h'] + 24, $stations));
@endphp
<figure data-map-preview style="margin:0">
    <svg viewBox="0 0 {{ $w }} {{ $h }}" role="img" aria-label="Floor map preview" style="width:100%;max-height:420px;background:#0d0d10;border-radius:.6rem">
        @foreach ($stations as $s)
            @php
                $cx = $s['x'] + $s['w'] / 2;
                $cy = $s['y'] + $s['h'] / 2;
                [$lx, $ly, $anchor] = match ($s['label']) {
                    'left' => [$s['x'] - 6, $cy, 'end'],
                    'bottom' => [$cx, $s['y'] + $s['h'] + 14, 'middle'],
                    'side' => [$s['x'] + $s['w'] + 6, $cy, 'start'],
                    default => [$cx, $s['y'] - 6, 'middle'],
                };
            @endphp
            <g transform="rotate({{ $s['rotation'] }} {{ $cx }} {{ $cy }})">
                <rect x="{{ $s['x'] }}" y="{{ $s['y'] }}" width="{{ $s['w'] }}" height="{{ $s['h'] }}" rx="6"
                      fill="{{ $s['current'] ? 'rgba(250,2,107,.35)' : 'rgba(255,255,255,.08)' }}"
                      stroke="{{ $s['current'] ? '#fa026b' : 'rgba(255,255,255,.3)' }}" stroke-width="{{ $s['current'] ? 2 : 1 }}"
                      @unless ($s['active']) stroke-dasharray="4 3" @endunless />
            </g>
            <text x="{{ $lx }}" y="{{ $ly }}" text-anchor="{{ $anchor }}" dominant-baseline="middle" font-size="11"
                  fill="{{ $s['current'] ? '#fa026b' : 'rgba(255,255,255,.7)' }}">{{ $s['name'] }}</text>
        @endforeach
    </svg>
    <figcaption style="font-size:.8rem;opacity:.65;margin-top:.3rem">Pink is the table you're editing. Dashed tables are switched off.</figcaption>
</figure>
