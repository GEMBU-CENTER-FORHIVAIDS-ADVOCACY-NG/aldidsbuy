<?php

namespace Database\Factories;

use App\Enums\ShopRole;
use App\Models\Membership;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Membership> */
class MembershipFactory extends Factory
{
    protected $model = Membership::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'user_id' => User::factory(),
            'role' => ShopRole::Cashier->value,
        ];
    }

    public function role(ShopRole $role): static
    {
        return $this->state(fn () => ['role' => $role->value]);
    }
}
