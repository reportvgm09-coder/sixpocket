@if ($menu->isNotEmpty())
    <section class="sec" id="cafe">
        <div class="sec-h">
            <div><p class="k">Order at your table</p><h2>The café</h2></div>
            <a href="{{ route('menu') }}">Full menu →</a>
        </div>
        <div class="menu-rail">
            @foreach ($menu as $item)
                <a class="mi" href="{{ route('menu') }}">
                    <x-menu-photo :item="$item" />
                    <b>{{ $item->name }}</b>
                    <span>{{ \App\Support\Money::format($item->price_paise) }}</span>
                </a>
            @endforeach
        </div>
    </section>
@endif
