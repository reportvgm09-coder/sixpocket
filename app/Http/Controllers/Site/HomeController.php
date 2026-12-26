<?php

namespace App\Http\Controllers\Site;

use App\Booking\BookingRules;
use App\Booking\LiveFloor;
use App\Booking\OpeningHours;
use App\Enums\Game;
use App\Http\Controllers\Controller;
use App\Hub\TodayPause;
use App\Members\CurrentMember;
use App\Models\Club;
use App\Models\MenuItem;
use App\Models\Rate;
use App\Models\Station;
use App\Support\Mode;
use App\Support\Money;
use App\WhatsApp\WhatsApp;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The homepage: the live map, station cards, prices, café and visit
 * details. The map and the booking sheet are drawn by site.js from the
 * data in #sp-data; everything else works without JavaScript.
 */
final class HomeController extends Controller
{
    private const DOTS = ['in_use' => 'busy', 'soon' => 'soon', 'free' => 'free', 'off' => 'off', 'unknown' => 'off'];

    public function __invoke(Request $request): Response|RedirectResponse
    {
        // The club PC has no customer site: it opens on the counter.
        if (Mode::isHub()) {
            return redirect('/counter');
        }

        $club = Club::current();
        $now = CarbonImmutable::now();
        $rules = BookingRules::current();
        $live = LiveFloor::for($club, $now);
        $states = collect($live['stations'])->keyBy('id');
        $stations = $club->stations()->orderBy('sort')->orderBy('id')->get();
        $active = $stations->where('active', true)->values();
        $rates = $this->rates($club);

        $cards = $active->map(fn (Station $station) => [
            'id' => $station->id,
            'game' => $station->game->value,
            'name' => $station->name,
            'state' => $states[$station->id]['state'],
            'dot' => self::DOTS[$states[$station->id]['state']],
            'note' => $states[$station->id]['note'],
            'price' => $this->cardPrice($station->game, $rates),
        ]);

        $member = CurrentMember::get($request)?->customer;

        $page = response()->view('site.home', [
            'club' => $club,
            'messages' => $club->messagesOn() && app(WhatsApp::class)->ready(),
            'status' => $live['paused'] ? 'Live view paused' : $live['open']['label'],
            'open' => $live['open']['open'],
            'paused' => $live['paused'],
            'cards' => $cards,
            'free' => $cards->where('state', 'free')->count(),
            'games' => $this->games($cards),
            'rates' => $rates,
            'prices' => $this->prices($active, $rates),
            'tapes' => $this->tapes($rates),
            'from' => Money::format(min(array_map(fn ($r) => is_array($r) ? min($r) : $r, $rates))),
            'menu' => $this->menu($club),
            'hours' => OpeningHours::summary($club),
            'jsonLd' => $this->json($this->jsonLd($club)),
            'data' => $this->json([
                'csrf' => csrf_token(),
                'member' => $member ? Str::before($member->displayName(), ' ') : null,
                'stations' => $stations->map(fn (Station $s) => [
                    'id' => $s->id, 'slug' => Str::slug($s->name), 'name' => $s->name,
                    'game' => $s->game->value, 'number' => $s->number,
                    'x' => $s->map_x, 'y' => $s->map_y, 'w' => $s->map_w, 'h' => $s->map_h,
                    'rotation' => (int) $s->rotation, 'label' => $s->label_side, 'active' => $s->active,
                ])->all(),
                'rates' => $rates,
                'live' => $live,
                'dates' => $this->dates($club, $now, $rules->windowDays),
                'durations' => $rules->durations,
                'grace' => $rules->graceMinutes,
                'contact' => ['phone' => $club->phone, 'whatsapp' => $club->whatsapp, 'maps' => $club->maps_url],
                'endpoints' => [
                    'live' => route('api.live', absolute: false),
                    'availability' => route('api.availability', absolute: false),
                    'bookings' => route('api.bookings', absolute: false),
                ],
            ]),
        ]);

        return $member ? $page->header('Cache-Control', 'no-store, private') : $page;
    }

    /**
     * Paise per hour by game; PS5 by players.
     *
     * @return array<string, int|array<string, int>>
     */
    private function rates(Club $club): array
    {
        $rows = Rate::where('club_id', $club->id)->get();
        $rates = [];
        foreach (Game::cases() as $game) {
            $forGame = $rows->where('game', $game);
            if ($forGame->isEmpty()) {
                continue;
            }
            $rates[$game->value] = $game === Game::Ps5
                ? collect(['single', 'double'])
                    ->mapWithKeys(fn ($mode) => [$mode => $forGame->first(fn (Rate $r) => $r->mode?->value === $mode)?->paise_per_hour])
                    ->filter()->all()
                : $forGame->first()->paise_per_hour;
        }

        return $rates;
    }

    private function cardPrice(Game $game, array $rates): array
    {
        $rate = $rates[$game->value] ?? null;

        return is_array($rate)
            ? ['amount' => Money::format(min($rate)), 'per' => '/ hr · single']
            : ['amount' => $rate ? Money::format($rate) : '', 'per' => '/ hr'];
    }

    /**
     * The filter chips: each game with its free count.
     */
    private function games(Collection $cards): array
    {
        return collect(Game::cases())
            ->filter(fn (Game $game) => $cards->contains('game', $game->value))
            ->map(fn (Game $game) => [
                'game' => $game->value,
                'label' => $game->label(),
                'free' => $cards->where('game', $game->value)->where('state', 'free')->count(),
            ])->values()->all();
    }

    private function prices(Collection $active, array $rates): array
    {
        $count = fn (Game $game) => $active->where('game', $game)->count();
        $rupees = fn (int $paise) => ltrim(Money::format($paise), '₹');
        $cards = [];

        foreach (Game::cases() as $game) {
            $rate = $rates[$game->value] ?? null;
            if (! $rate || ! $count($game)) {
                continue;
            }
            $n = $count($game);
            $cards[] = [
                'game' => $game->label(),
                'about' => match ($game) {
                    Game::Snooker => $n.' full-size '.Str::plural('table', $n),
                    Game::Pool => $n.' '.Str::plural('table', $n),
                    Game::Ps5 => $n.' '.Str::plural('console', $n).' · single / double',
                },
                'amounts' => is_array($rate)
                    ? collect($rate)->map(fn ($paise, $mode) => ['rupees' => $rupees($paise), 'per' => $mode])->values()->all()
                    : [['rupees' => $rupees($rate), 'per' => 'per hour']],
            ];
        }

        return $cards;
    }

    /**
     * The words on the two scrolling tapes.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private function tapes(array $rates): array
    {
        $words = [];
        foreach ($rates as $game => $rate) {
            $label = Game::from($game)->label();
            foreach (is_array($rate) ? $rate : ['' => $rate] as $mode => $paise) {
                $words[] = trim("{$label} {$mode}").' '.Money::format($paise).'/hr';
            }
        }
        $words[] = 'Café inside';

        return [$words, ['Book in 3 taps', 'Pay at the club', 'Live table availability', 'No sign-up']];
    }

    /**
     * Up to 8 café items for the homepage row, in menu order.
     */
    private function menu(Club $club): Collection
    {
        return MenuItem::query()
            ->join('menu_categories', 'menu_categories.id', '=', 'menu_items.menu_category_id')
            ->where('menu_items.club_id', $club->id)
            ->where('menu_items.on_website', true)
            ->where('menu_items.available', true)
            ->orderBy('menu_categories.sort')->orderBy('menu_categories.id')
            ->orderBy('menu_items.sort')->orderBy('menu_items.id')
            ->select('menu_items.*')
            ->limit(8)
            ->get();
    }

    /**
     * The dates the booking sheet offers: "Today", "Tomorrow", then weekdays.
     */
    private function dates(Club $club, CarbonImmutable $now, int $days): array
    {
        $paused = TodayPause::active($club, $now);

        return collect(OpeningHours::bookableDates($club, $now, $days))->map(fn (CarbonImmutable $date, int $i) => [
            'date' => $date->toDateString(),
            'top' => match ($i) {
                0 => 'Today',
                1 => 'Tomorrow',
                default => $date->format('D'),
            },
            'day' => $date->format('j'),
            'month' => $date->format('M'),
            'label' => $date->format('D j M'),
            'paused' => $paused && $i === 0, // the first bookable date is the business date
        ])->all();
    }

    private function jsonLd(Club $club): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $club->name,
            'url' => url('/'),
            'description' => 'Snooker, pool and PS5 with a café. Book a table online and pay at the club.',
            'telephone' => $club->phone,
            'address' => $club->address,
            'hasMap' => $club->maps_url,
            'openingHours' => OpeningHours::schemaOrg($club) ?: null,
        ]);
    }

    /**
     * JSON that is safe inside a <script> element.
     */
    private function json(array $data): string
    {
        return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
