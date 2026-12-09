<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Unit> */
class UnitFactory extends Factory
{
    protected $model = Unit::class;

    public function definition(): array
    {
        return [
            'shop_id' => Team::factory(),
            'name' => fake()->unique()->word(),
            'conversion_factor' => 1,
        ];
    }
}
