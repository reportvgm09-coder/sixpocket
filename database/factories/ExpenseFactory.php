<?php

namespace Database\Factories;

use App\Models\Club;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    public function definition(): array
    {
        $club = Club::current();

        return [
            'club_id' => $club->id,
            'expense_category_id' => fn () => ExpenseCategory::firstOrCreate(['club_id' => $club->id, 'name' => 'Other'], ['sort' => 7])->id,
            'spent_on' => now()->toDateString(),
            'amount_paise' => 50000,
            'method' => 'bank',
            'note' => null,
            'recorded_by' => fn () => User::factory()->owner($club)->create()->id,
            'source' => Expense::PANEL,
        ];
    }

    /**
     * A paid-out from the counter's cash drawer, by a staff login.
     */
    public function counter(): static
    {
        return $this->state(fn () => [
            'method' => 'cash',
            'note' => 'Milk',
            'source' => Expense::COUNTER,
            'recorded_by' => User::factory()->staff(Club::current())->create()->id,
        ]);
    }
}
