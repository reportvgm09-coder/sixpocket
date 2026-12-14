<?php

namespace App\Http\Controllers\Site;

use App\Booking\OpeningHours;
use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\MenuCategory;
use Illuminate\View\View;

/**
 * The full café menu, grouped by category. Items the owner keeps off the
 * website are left out; items that are sold out today stay, marked.
 */
final class MenuController extends Controller
{
    public function __invoke(): View
    {
        $club = Club::current();

        $categories = MenuCategory::where('club_id', $club->id)
            ->orderBy('sort')->orderBy('id')
            ->with(['items' => fn ($q) => $q->where('on_website', true)->orderBy('sort')->orderBy('id')])
            ->get()
            ->filter(fn (MenuCategory $category) => $category->items->isNotEmpty());

        return view('site.menu', [
            'club' => $club,
            'status' => OpeningHours::statusLabel($club, now()),
            'categories' => $categories,
        ]);
    }
}
