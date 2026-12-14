<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Club;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function owner(Club $club): static
    {
        return $this->withRole($club, Role::Owner);
    }

    public function staff(Club $club): static
    {
        return $this->withRole($club, Role::Staff);
    }

    private function withRole(Club $club, Role $role): static
    {
        return $this->afterCreating(fn (User $user) => $user->clubs()->attach($club, ['role' => $role->value]));
    }
}
