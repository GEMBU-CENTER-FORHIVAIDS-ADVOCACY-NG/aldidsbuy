<?php

namespace Database\Factories;

use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    protected $model = Team::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Supermarket',
            'currency_code' => 'NGN',
            'currency_symbol' => '₦',
            'currency_decimals' => 2,
            'tax_inclusive' => true,
            'tax_rate_bps' => 750,
            'allow_negative_stock' => false,
        ];
    }
}
