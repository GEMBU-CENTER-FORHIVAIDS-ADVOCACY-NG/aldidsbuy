<?php

namespace Database\Seeders;

use App\Enums\ShopRole;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Team;
use App\Models\Unit;
use App\Models\User;
use App\Services\SaleService;
use App\Services\StockService;
use App\Services\WalletService;
use App\ShopContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['code' => 'NGN', 'name' => 'Nigerian Naira', 'symbol' => '₦', 'decimals' => 2],
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimals' => 2],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'decimals' => 2],
            ['code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'decimals' => 2],
        ] as $currency) {
            Currency::firstOrCreate(['code' => $currency['code']], $currency);
        }

        $owner = User::firstOrCreate(
            ['email' => 'demo@aldidsbuy.test'],
            ['name' => 'Demo Owner', 'password' => Hash::make('password'), 'email_verified_at' => now()],
        );

        $context = app(ShopContext::class);
        $stock = app(StockService::class);
        $wallets = app(WalletService::class);
        $sales = app(SaleService::class);

        $shopDefs = [
            ['name' => 'AldidsBuy Main', 'city' => 'Lagos'],
            ['name' => 'AldidsBuy Branch', 'city' => 'Abuja'],
        ];

        foreach ($shopDefs as $index => $def) {
            $shop = Team::firstOrCreate(
                ['slug' => 'aldidsbuy-'.($index === 0 ? 'main' : 'branch')],
                [
                    'name' => $def['name'], 'address' => '1 Market Street, '.$def['city'],
                    'phone' => '+234800000000'.$index, 'currency_code' => 'NGN', 'currency_symbol' => '₦',
                    'currency_decimals' => 2, 'tax_inclusive' => true, 'tax_rate_bps' => 750,
                    'receipt_header' => 'Welcome to '.$def['name'], 'created_by' => $owner->id,
                ],
            );
            Membership::firstOrCreate(['team_id' => $shop->id, 'user_id' => $owner->id], ['role' => ShopRole::Owner->value]);
            if ($index === 0) {
                $owner->forceFill(['current_team_id' => $shop->id])->save();
            }
            $context->set($shop);

            $categories = collect(['Groceries', 'Beverages', 'Snacks', 'Household', 'Personal Care', 'Frozen'])
                ->map(fn ($name) => Category::withoutGlobalScope('shop')->firstOrCreate(['shop_id' => $shop->id, 'name' => $name]));
            $brands = collect(['Aldids', 'FreshCo', 'ValuePlus'])
                ->map(fn ($name) => Brand::withoutGlobalScope('shop')->firstOrCreate(['shop_id' => $shop->id, 'name' => $name]));
            $piece = Unit::withoutGlobalScope('shop')->firstOrCreate(['shop_id' => $shop->id, 'name' => 'piece'], ['conversion_factor' => 1]);
            Unit::withoutGlobalScope('shop')->firstOrCreate(
                ['shop_id' => $shop->id, 'name' => 'carton'],
                ['base_unit_id' => $piece->id, 'conversion_factor' => 24],
            );
            $suppliers = collect(range(1, 4))->map(fn ($i) => Supplier::withoutGlobalScope('shop')->firstOrCreate(
                ['shop_id' => $shop->id, 'name' => "Demo Supplier {$i}"],
                ['phone' => '+23490000000'.$i, 'payment_terms_days' => 30],
            ));

            // ~200 products in the main shop, ~50 in the branch.
            $count = $index === 0 ? 200 : 50;
            $words = ['Rice', 'Beans', 'Garri', 'Oil', 'Flour', 'Sugar', 'Milk', 'Tea', 'Coffee', 'Juice', 'Biscuit', 'Soap', 'Detergent', 'Pasta', 'Noodles', 'Tomato', 'Pepper', 'Salt', 'Water', 'Soda'];
            $sizes = ['500g', '1kg', '2kg', '5kg', '250ml', '1L', 'Pack of 6', 'Carton'];
            $products = [];
            for ($i = 1; $i <= $count; $i++) {
                $name = $words[$i % count($words)].' '.$sizes[$i % count($sizes)].' #'.$i;
                $cost = 20_000 + ($i * 137) % 480_000;
                $products[] = Product::withoutGlobalScope('shop')->firstOrCreate(
                    ['shop_id' => $shop->id, 'sku' => sprintf('SKU-%03d-%04d', $index + 1, $i)],
                    [
                        'name' => $name,
                        'barcode' => Product::generateBarcode($shop->id),
                        'category_id' => $categories[$i % $categories->count()]->id,
                        'brand_id' => $brands[$i % $brands->count()]->id,
                        'unit_id' => $piece->id,
                        'cost_price' => $cost,
                        'selling_price' => (int) round($cost * 1.3),
                        'tax_rate_bps' => 750,
                        'reorder_level' => 10,
                        'is_active' => true, 'track_stock' => true,
                    ],
                );
            }

            foreach ($products as $i => $product) {
                if (! $stock->levelFor($shop->id, $product->id)) {
                    $stock->apply($shop->id, $product, 20 + ($i % 40), 'opening', (int) $product->cost_price, null, $owner, 'Opening stock');
                }
            }

            $customers = collect(range(1, 12))->map(function ($i) use ($shop, $wallets, $owner) {
                $customer = Customer::withoutGlobalScope('shop')->firstOrCreate(
                    ['shop_id' => $shop->id, 'phone' => '+23481000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)],
                    ['name' => "Demo Customer {$i}", 'credit_limit' => 1_000_000, 'credit_terms_days' => 30, 'whatsapp_opt_in' => $i % 2 === 0, 'sms_opt_in' => true],
                );
                $wallets->walletFor($shop->id, $customer);
                if ($wallets->walletFor($shop->id, $customer, false)->balance === 0 && $i % 3 === 0) {
                    $wallets->topUp($shop->id, $customer, 50_000, 'cash', null, $owner, 'Demo top-up');
                }

                return $customer;
            });

            // A few demo sales (cash, wallet, credit) in the main shop only.
            if ($index === 0 && $products[0]) {
                $sales->create($shop->id, [
                    'items' => [['product_id' => $products[0]->id, 'quantity' => 2]],
                    'payments' => [['method' => 'cash', 'amount' => 10_000_000]],
                ], $owner);
                $customer = $customers->first();
                if ($customer) {
                    $sales->create($shop->id, [
                        'customer_id' => $customer->id,
                        'items' => [['product_id' => $products[1]->id, 'quantity' => 1]],
                        'payments' => [['method' => 'credit', 'amount' => 10_000_000]],
                    ], $owner);
                }
            }
        }

        $context->clear();
    }
}
