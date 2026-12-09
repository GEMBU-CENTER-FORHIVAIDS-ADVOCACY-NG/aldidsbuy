<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return [
            'shop_id' => Team::factory(),
            'name' => fake()->name(),
            'phone' => '+234'.fake()->unique()->numerify('##########'),
            'email' => fake()->optional()->unique()->safeEmail(),
            'credit_limit' => 500_000, // ₦5,000.00 in kobo
            'credit_terms_days' => 30,
            'is_active' => true,
        ];
    }
}
