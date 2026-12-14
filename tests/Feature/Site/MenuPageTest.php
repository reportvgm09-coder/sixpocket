<?php

use App\Models\MenuCategory;

beforeEach(function () {
    $this->club = readyClub();
});

it('lists the website menu by category', function () {
    $cafe = $this->club->taxCategories()->where('name', 'Café food and drinks')->value('id');
    $snacks = MenuCategory::create(['club_id' => $this->club->id, 'name' => 'Snacks', 'sort' => 2, 'tax_category_id' => $cafe]);
    menuItem($this->club, 'Cold coffee', 90); // in Drinks
    menuItem($this->club, 'Lime soda', 50, available: false);
    menuItem($this->club, 'Secret shake', 150)->update(['on_website' => false]);
    menuItem($this->club, 'Fries', 100)->update(['menu_category_id' => $snacks->id, 'description' => 'Salted, crisp']);

    $this->get('/menu')
        ->assertOk()
        ->assertSeeInOrder(['Drinks', 'Cold coffee', '₹90', 'Lime soda', 'Not available today', 'Snacks', 'Fries', 'Salted, crisp', '₹100'])
        ->assertDontSee('Secret shake');
});

it('has a privacy notice', function () {
    $this->get('/privacy')
        ->assertOk()
        ->assertSee('name and mobile number')
        ->assertSee('12 months');
});
