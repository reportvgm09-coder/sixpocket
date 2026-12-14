<div class="tapes" aria-hidden="true">
    @foreach ($tapes as $i => $words)
        <div class="tape tape-{{ $i + 1 }}"><div class="track">
            @for ($n = 0; $n < 4; $n++)
                @foreach ($words as $word)<span>{{ $word }}</span>@endforeach
            @endfor
        </div></div>
    @endforeach
</div>

<section class="sec" id="prices">
    <div class="sec-h"><div><p class="k">Per hour</p><h2>Prices</h2></div></div>
    <div class="pcards">
        @foreach ($prices as $price)
            <div class="pc">
                <h3>{{ $price['game'] }}</h3>
                <p class="m">{{ $price['about'] }}</p>
                <div class="n @if (count($price['amounts']) > 1) duo @endif">
                    @foreach ($price['amounts'] as $amount)
                        <div><sup>₹</sup>{{ $amount['rupees'] }}<small>{{ $amount['per'] }}</small></div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
    <p class="incl">Prices include GST. Pay at the club after you play.</p>
</section>
