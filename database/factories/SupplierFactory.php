<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Supplier> */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    public function definition(): array
    {
        return [
            'shop_id' => Team::factory(),
            'name' => fake()->unique()->company(),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->unique()->safeEmail(),
            'payment_terms_days' => 30,
            'is_active' => true,
        ];
    }
}
