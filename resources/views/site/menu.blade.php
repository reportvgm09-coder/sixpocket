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

            @forelse ($categories as $category)
                <section class="menu-cat">
                    <h2>{{ $category->name }}</h2>
                    <ul class="menu-list">
                        @foreach ($category->items as $item)
                            <li @class(['na' => ! $item->available, 'has-photo' => $item->photo_path])>
                                @if ($item->photo_path)
                                    <img class="menu-photo" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($item->photo_path) }}" alt="" width="72" height="72" loading="lazy" decoding="async">
                                @endif
                                <div class="menu-text">
                                    <b>
                                        @if (! is_null($item->veg))
                                            <i @class(['veg', 'nv' => ! $item->veg]) title="{{ $item->veg ? 'Veg' : 'Non-veg' }}"><span class="sr">{{ $item->veg ? 'Veg' : 'Non-veg' }}</span></i>
                                        @endif
                                        {{ $item->name }}
                                    </b>
                                    @if ($item->description)
                                        <p>{{ $item->description }}</p>
                                    @endif
                                    @unless ($item->available)
                                        <p class="na-note">Not available today</p>
                                    @endunless
                                </div>
                                <span class="price">{{ \App\Support\Money::format($item->price_paise) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @empty
                <p class="lead">The menu is on its way. Ask at the counter what's on today.</p>
            @endforelse

            <p class="incl">Prices include GST.</p>
            <a class="again" href="{{ route('home') }}"><svg aria-hidden="true"><use href="#i-back"/></svg>Book a table</a>
        </main>

        @include('site.partials.footer')
    </div>
</x-layouts.site>
