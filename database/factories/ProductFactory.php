<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $cost = fake()->numberBetween(100, 500_000);

        return [
            'shop_id' => Team::factory(),
            'name' => fake()->unique()->words(3, true),
            'sku' => 'SKU-'.strtoupper(fake()->unique()->bothify('######')),
            'barcode' => null,
            'cost_price' => $cost,
            'selling_price' => (int) round($cost * 1.25),
            'tax_rate_bps' => 750,
            'reorder_level' => 5,
            'is_active' => true,
            'track_stock' => true,
        ];
    }
}
