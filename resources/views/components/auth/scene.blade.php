@php
    // Ball positions as % of the table top; sprite index from balls.webp.
    $balls = [
        [23.4, 36, 2], [23.4, 50, 3], [23.4, 64, 1],   // green, brown, yellow on the baulk line
        [50, 50, 4], [72.5, 50, 5], [90, 50, 6],        // blue, pink, black
        [17.5, 44, 7],                                  // cue ball in the D
    ];
    foreach (range(0, 4) as $row) {                     // 15 reds racked behind the pink
        foreach (range(0, $row) as $n) {
            $balls[] = [75.3 + $row * 2.9, 50 + ($n - $row / 2) * 5.6, 0];
        }
    }
@endphp
<div class="scene" data-scene data-lamp="off" aria-hidden="true">
    <div class="rig">
        <div class="table">
            <div class="shadow"></div>
            <div class="pool-of-light"></div>
            <div class="face front"></div>
            <div class="face right"></div>
            <div class="top"></div>
            @foreach ($balls as [$x, $y, $i])
                <i class="ball" style="left:{{ $x }}%;top:{{ $y }}%;--i:{{ $i }}"></i>
            @endforeach
        </div>
    </div>
    <div class="beam"></div>
    <div class="lamp"><span class="cord"></span><span class="cord"></span><span class="shade"></span></div>
</div>
