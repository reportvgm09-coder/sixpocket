<?php

namespace Database\Factories;

use App\Models\Club;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Club>
 */
class ClubFactory extends Factory
{
    public function definition(): array
    {
        $name = 'The Six Pocket '.fake()->unique()->city();

        return ['name' => $name, 'slug' => Str::slug($name)];
    }
}
