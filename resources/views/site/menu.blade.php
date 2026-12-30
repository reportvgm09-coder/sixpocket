<x-layouts.site
    :title="'Café menu · '.$club->name"
    :description="'The café menu at '.$club->name.': drinks and snacks, served at your table and added to your table\'s bill.'"
    class="page-menu">
    <div class="shell">
        @include('site.partials.header')

        <main class="page">
            <p class="k">The café</p>
            <h1 class="page-h">Menu</h1>
            <p class="lead">Order at the counter or from your table. It goes on the same bill as your table.</p>

            @if ($categories->isNotEmpty())
                <nav class="menu-tabs" aria-label="Menu sections">
                    @foreach ($categories as $category)
                        <a href="#menu-{{ $category->id }}">{{ $category->name }}</a>
                    @endforeach
                    @if ($categories->pluck('items')->flatten()->contains('veg', false))
                        <label class="veg-only"><input type="checkbox" id="veg-only"><i class="veg" aria-hidden="true"></i>Veg only</label>
                    @endif
                </nav>
            @endif

            @forelse ($categories as $category)
                <section @class(['menu-cat', 'nv-cat' => $category->items->every(fn ($i) => $i->veg === false)]) id="menu-{{ $category->id }}">
                    <h2>{{ $category->name }} <small>{{ $category->items->count() }}</small></h2>
                    <ul class="menu-cards">
                        @foreach ($category->items as $item)
                            <li @class(['na' => ! $item->available, 'nv-item' => $item->veg === false])>
                                <div class="pic-box">
                                    <x-menu-photo :item="$item" size="400" />
                                    @if (! is_null($item->veg))
                                        <i @class(['veg', 'nv' => ! $item->veg]) title="{{ $item->veg ? 'Veg' : 'Non-veg' }}"><span class="sr">{{ $item->veg ? 'Veg' : 'Non-veg' }}</span></i>
                                    @endif
                                </div>
                                <div class="menu-text">
                                    <b>{{ $item->name }}</b>
                                    @if ($item->description)
                                        <p>{{ $item->description }}</p>
                                    @endif
                                    @unless ($item->available)
                                        <p class="na-note">Not available today</p>
                                    @endunless
                                    <span class="price">{{ \App\Support\Money::format($item->price_paise) }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @empty
                <p class="lead">The menu is on its way. Ask at the counter what's on today.</p>
            @endforelse

            <p class="incl">Prices include GST. Some photos are for illustration.</p>
            <a class="again" href="{{ route('home') }}"><svg aria-hidden="true"><use href="#i-back"/></svg>Book a table</a>
        </main>

        @include('site.partials.footer')
    </div>
</x-layouts.site>
