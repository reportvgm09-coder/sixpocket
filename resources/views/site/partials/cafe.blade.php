@if ($menu->isNotEmpty())
    <section class="sec" id="cafe">
        <div class="sec-h">
            <div><p class="k">Order at your table</p><h2>The café</h2></div>
            <a href="{{ route('menu') }}">Full menu →</a>
        </div>
        <div class="menu-rail">
            @foreach ($menu as $i => $item)
                <div class="mi">
                    <div class="ph ph-{{ $i % 4 }}" aria-hidden="true"><span>{{ mb_substr($item->name, 0, 1) }}</span></div>
                    <b>{{ $item->name }}</b>
                    <span>{{ \App\Support\Money::format($item->price_paise) }}</span>
                </div>
            @endforeach
        </div>
    </section>
@endif
