<?php

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Reference data every environment needs.
        foreach ([
            ['code' => 'NGN', 'name' => 'Nigerian Naira', 'symbol' => '₦', 'decimals' => 2],
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimals' => 2],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'decimals' => 2],
            ['code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'decimals' => 2],
        ] as $currency) {
            Currency::firstOrCreate(['code' => $currency['code']], $currency);
        }

        // Demo data (known demo@aldidsbuy.test owner account, sample shops and
        // products) must never reach production: seeding there would plant a
        // publicly-known owner login. db:seed is safe to run in production —
        // it only seeds the currencies above.
        if (in_array(config('app.env'), ['local', 'testing'], true)) {
            $this->call(DemoSeeder::class);
        }
    }
}
