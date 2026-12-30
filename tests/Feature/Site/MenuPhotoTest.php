<?php

use App\Support\MenuPhoto;

it('has a file and a credit for every stock photo', function () {
    $credits = file_get_contents(public_path('images/menu/CREDITS.md'));

    foreach (array_keys(MenuPhoto::STOCK) as $file) {
        expect(public_path("images/menu/{$file}.webp"))->toBeFile()
            ->and($credits)->toContain("{$file}.webp");
    }
});

it('picks a stock photo by the words in the name', function (string $name, ?string $file) {
    expect(MenuPhoto::stock($name))->toBe($file);
})->with([
    ['Masala chai', 'chai'],
    ['Lemon tea', 'tea'],
    ['COLD COFFEE', 'cold-coffee'],
    ['Filter coffee', 'coffee'],
    ['Cheese Maggi', 'noodles'],
    ['Lime water', 'lime-soda'],
    ['Water', 'water'],
    ['Steak', null], // not "tea"
    ['Watermelon juice', null],
    ['House special', null],
]);

it('shows the owner’s photo before a stock one, and a plain tile when nothing fits', function () {
    $club = readyClub();
    menuItem($club, 'Masala chai', 30);
    menuItem($club, 'Fries', 100)->update(['photo_path' => 'menu/ours.webp']);
    menuItem($club, 'House special', 150);

    $this->get('/menu')->assertOk()
        ->assertSee('images/menu/chai.webp')
        ->assertSee('menu/ours.webp')
        ->assertDontSee('images/menu/fries.webp')
        ->assertSee('<span>H</span>', false);
});
