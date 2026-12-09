<?php

namespace Database\Factories;

use App\Models\Membership;
use App\Models\Team;
use App\Models\User;
use App\ShopContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** Create a shop for this user (as owner by default) and make it current. */
    public function withShop(string $role = 'owner', ?Team $team = null): static
    {
        return $this->afterCreating(function (User $user) use ($role, $team) {
            $team ??= Team::factory()->create();
            Membership::create([
                'team_id' => $team->id, 'user_id' => $user->id, 'role' => $role,
            ]);
            $user->forceFill(['current_team_id' => $team->id])->save();
            app(ShopContext::class)->set($team);
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
