<?php

namespace App\Support;

use App\Models\MenuItem;
use Illuminate\Support\Facades\Storage;

/**
 * The picture for a café item: the owner's own photo, else a stock photo that
 * fits the item's name (public/images/menu, credits beside them), else none.
 */
final class MenuPhoto
{
    /** File name => words in an item's name. The first match wins, so the more exact come first.
     *  No meat in any of them: a veg item may get one. */
    public const STOCK = [
        'cold-coffee' => ['cold coffee', 'iced coffee', 'frappe'],
        'lime-soda' => ['lime soda', 'lemon soda', 'lime water', 'nimbu', 'lemonade', 'mojito'],
        'milkshake' => ['milkshake', 'shake'],
        'chai' => ['chai', 'masala tea', 'milk tea'],
        'tea' => ['tea'],
        'coffee' => ['coffee', 'cappuccino', 'latte', 'espresso'],
        'noodles' => ['maggi', 'noodles', 'noodle', 'chowmein'],
        'sandwich' => ['sandwich'],
        'pizza' => ['pizza'],
        'samosa' => ['samosa'],
        'momos' => ['momos', 'momo'],
        'fries' => ['fries', 'french fry'],
        'water' => ['water'],
    ];

    public static function url(MenuItem $item): ?string
    {
        if ($item->photo_path) {
            return Storage::disk('public')->url($item->photo_path);
        }

        $file = self::stock($item->name);

        return $file ? asset("images/menu/{$file}.webp") : null;
    }

    /** The stock photo that fits a name, matching whole words only ("tea", not "steak"). */
    public static function stock(string $name): ?string
    {
        foreach (self::STOCK as $file => $words) {
            foreach ($words as $word) {
                if (preg_match('/\b'.preg_quote($word, '/').'\b/iu', $name)) {
                    return is_file(public_path("images/menu/{$file}.webp")) ? $file : null;
                }
            }
        }

        return null;
    }
}
