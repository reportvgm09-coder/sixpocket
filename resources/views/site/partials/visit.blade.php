@php
    $links = array_filter([
        $club->phone ? ['href' => 'tel:'.$club->phone, 'icon' => 'i-phone', 'label' => 'Call', 'class' => ''] : null,
        $club->whatsapp ? ['href' => 'https://wa.me/'.$club->whatsapp, 'icon' => 'i-wa', 'label' => 'WhatsApp', 'class' => 'wa'] : null,
        $club->maps_url ? ['href' => $club->maps_url, 'icon' => 'i-pin', 'label' => 'Directions', 'class' => ''] : null,
    ]);
@endphp
<section class="sec" id="visit">
    <div class="sec-h"><div><p class="k">Find us</p><h2>Visit</h2></div></div>
    <div class="visit">
        <div class="mapph" aria-hidden="true"></div>
        <div class="in">
            <h3>{{ $club->name }}</h3>
            @if ($club->address)
                <p>{{ $club->address }}</p>
            @endif
            <ul class="hours">
                @foreach ($hours as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
            @if ($links)
                <div class="acts">
                    @foreach ($links as $link)
                        <a href="{{ $link['href'] }}" class="{{ $link['class'] }}" @if ($link['label'] !== 'Call') target="_blank" rel="noopener" @endif>
                            <svg width="17" height="17" aria-hidden="true"><use href="#{{ $link['icon'] }}"/></svg>{{ $link['label'] }}
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>
