<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\PriceTier;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Services\SaleService;
use App\Services\StockService;
use App\Services\WalletService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class SaleTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomer($team, int $creditLimit = 500_000_00): Customer
    {
        return Customer::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'name' => 'POS Customer', 'phone' => '+2348033333333',
            'credit_limit' => $creditLimit,
        ]);
    }

    public function test_cash_checkout_deducts_stock_assigns_sequential_invoice_and_caps_change(): void
    {
        [$user, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team, ['selling_price' => 150_00], 10);
        $sales = app(SaleService::class);

        $first = $sales->create($team->id, [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 400_00]], // tendered ₦400 for a ₦300 sale
        ], $user);
        $this->assertSame('INV-000001', $first['sale']->invoice_no);
        $this->assertSame(300_00, (int) $first['sale']->total);
        $this->assertSame(300_00, (int) $first['sale']->paid_amount);
        $this->assertSame(0, (int) $first['sale']->due_amount);
        $this->assertSame(100_00, $first['change']);
        $this->assertSame(8.0, (float) app(StockService::class)->levelFor($team->id, $product->id)->quantity);
        // VAT-inclusive tax portion at 7.5%: 30000 - 30000/1.075 = 2093
        $this->assertSame(2093, (int) $first['sale']->tax);

        $second = $sales->create($team->id, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 150_00]],
        ], $user);
        $this->assertSame('INV-000002', $second['sale']->invoice_no);
    }

    public function test_split_wallet_and_credit_payments(): void
    {
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team);
        $product = $this->makeProduct($team, ['selling_price' => 150_00], 5);
        app(WalletService::class)->topUp($team->id, $customer, 100_00, 'cash', null, $user);

        $result = app(SaleService::class)->create($team->id, [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [
                ['method' => 'wallet', 'amount' => 100_00],
                ['method' => 'credit', 'amount' => 50_00],
            ],
        ], $user);

        $this->assertSame(100_00, (int) $result['sale']->paid_amount);
        $this->assertSame(50_00, (int) $result['sale']->due_amount);
        $this->assertSame(-50_00, (int) app(WalletService::class)->walletFor($team->id, $customer, false)->balance);
    }

    public function test_oversell_and_credit_breach_roll_back_everything(): void
    {
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team, 10_00);
        $product = $this->makeProduct($team, ['selling_price' => 150_00], 1);
        $sales = app(SaleService::class);

        try {
            $sales->create($team->id, [
                'items' => [['product_id' => $product->id, 'quantity' => 2]],
                'payments' => [['method' => 'cash', 'amount' => 1000_00]],
            ], $user);
            $this->fail('Expected oversell to fail.');
        } catch (DomainException) {
            $this->assertSame(0, Sale::withoutGlobalScope('shop')->count());
            $this->assertSame(1.0, (float) app(StockService::class)->levelFor($team->id, $product->id)->quantity);
            // Invoice counter rolled back too: next successful sale is INV-000001.
        }

        try {
            $sales->create($team->id, [
                'customer_id' => $customer->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'payments' => [['method' => 'credit', 'amount' => 150_00]], // limit is only ₦10
            ], $user);
            $this->fail('Expected credit-limit breach.');
        } catch (DomainException) {
            $this->assertSame(0, Sale::withoutGlobalScope('shop')->count());
            $this->assertSame(1.0, (float) app(StockService::class)->levelFor($team->id, $product->id)->quantity);
            $wallet = app(WalletService::class)->walletFor($team->id, $customer, false);
            $this->assertSame(0, (int) ($wallet?->balance ?? 0)); // wallet creation itself rolled back
        }

        $ok = $sales->create($team->id, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 150_00]],
        ], $user);
        $this->assertSame('INV-000001', $ok['sale']->invoice_no);
    }

    public function test_idempotency_key_prevents_double_checkout(): void
    {
        [$user, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team, [], 5);
        $sales = app(SaleService::class);
        $payload = [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 150_00]],
            'idempotency_key' => 'checkout-attempt-42',
        ];

        $first = $sales->create($team->id, $payload, $user);
        $second = $sales->create($team->id, $payload, $user);
        $this->assertSame($first['sale']->id, $second['sale']->id);
        $this->assertSame(4.0, (float) app(StockService::class)->levelFor($team->id, $product->id)->quantity);
        $this->assertSame(1, Sale::withoutGlobalScope('shop')->count());
    }

    public function test_held_sale_completes_later_without_double_stock_deduction(): void
    {
        [$user, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team, [], 5);
        $sales = app(SaleService::class);

        $held = $sales->create($team->id, [
            'status' => 'held',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ], $user)['sale'];
        $this->assertSame('held', $held->status);
        $this->assertNull($held->invoice_no);
        $this->assertSame(5.0, (float) app(StockService::class)->levelFor($team->id, $product->id)->quantity);

        $completed = $sales->completeHeld($held, [['method' => 'cash', 'amount' => 300_00]], $user);
        $this->assertSame('completed', $completed['sale']->status);
        $this->assertSame('INV-000001', $completed['sale']->invoice_no);
        $this->assertSame(3.0, (float) app(StockService::class)->levelFor($team->id, $product->id)->quantity);
    }

    public function test_void_reverses_stock_and_wallet_and_cannot_repeat(): void
    {
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team);
        $product = $this->makeProduct($team, [], 5);
        app(WalletService::class)->topUp($team->id, $customer, 200_00, 'cash', null, $user);
        $sales = app(SaleService::class);

        $sale = $sales->create($team->id, [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'wallet', 'amount' => 100_00], ['method' => 'credit', 'amount' => 50_00]],
        ], $user)['sale'];

        $sales->void($sale, $user, 'Mistake at till');
        $this->assertSame('void', $sale->fresh()->status);
        $this->assertSame(5.0, (float) app(StockService::class)->levelFor($team->id, $product->id)->quantity);
        $this->assertSame(200_00, (int) app(WalletService::class)->walletFor($team->id, $customer, false)->balance);

        $this->expectException(DomainException::class);
        $sales->void($sale, $user, 'Again');
    }

    public function test_return_restocks_and_refunds_to_wallet_and_caps_quantity(): void
    {
        [$user, $team] = $this->makeShopUser();
        $customer = $this->makeCustomer($team);
        $product = $this->makeProduct($team, [], 5);
        $sales = app(SaleService::class);

        $sale = $sales->create($team->id, [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 300_00]],
        ], $user)['sale'];

        $return = $sales->returnSale($sale, [['product_id' => $product->id, 'quantity' => 1]], 'wallet', true, $user, 'Damaged');
        $this->assertSame(150_00, (int) $return->total);
        $this->assertSame(4.0, (float) app(StockService::class)->levelFor($team->id, $product->id)->quantity);
        $this->assertSame(150_00, (int) app(WalletService::class)->walletFor($team->id, $customer, false)->balance);

        $this->expectException(ValidationException::class);
        $sales->returnSale($sale, [['product_id' => $product->id, 'quantity' => 5]], 'wallet', true, $user);
    }

    public function test_tax_exclusive_shop_adds_vat_on_top(): void
    {
        [$user, $team] = $this->makeShopUser(teamOverrides: ['tax_inclusive' => false]);
        $product = $this->makeProduct($team, ['selling_price' => 100_00], 5);

        $result = app(SaleService::class)->create($team->id, [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 107_50]],
        ], $user);

        $this->assertSame(750, (int) $result['sale']->tax);
        $this->assertSame(107_50, (int) $result['sale']->total);
    }

    public function test_pos_product_grid_is_paginated_and_searchable(): void
    {
        [$user, $team] = $this->makeShopUser();
        for ($i = 1; $i <= 30; $i++) {
            $this->makeProduct($team, ['name' => sprintf('PosItem %02d', $i)], 5);
        }
        $this->makeProduct($team, ['name' => 'UniqueWidget'], 5);

        $page1 = $this->actingAs($user)->get('/pos')->assertOk()->viewData('page');
        $this->assertSame(24, count($page1['props']['products']['data']));
        $this->assertSame(31, $page1['props']['products']['total']);
        $this->assertSame(2, $page1['props']['products']['last_page']);

        $page2 = $this->actingAs($user)->get('/pos?page=2')->assertOk()->viewData('page');
        $this->assertSame(7, count($page2['props']['products']['data']));
        $this->assertSame(2, $page2['props']['products']['current_page']);

        $search = $this->actingAs($user)->get('/pos?search=UniqueWidget')->assertOk()->viewData('page');
        $this->assertSame(1, $search['props']['products']['total']);
        $this->assertSame('UniqueWidget', $search['props']['products']['data'][0]['name']);
    }

    public function test_variant_and_price_tier_pricing(): void
    {
        [$user, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team, ['selling_price' => 150_00, 'cost_price' => 100_00], 50);
        $large = ProductVariant::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'product_id' => $product->id, 'name' => 'Large',
            'selling_price' => 200_00, 'cost_price' => 130_00,
        ]);
        PriceTier::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'product_id' => $product->id, 'name' => 'Wholesale',
            'price' => 120_00, 'min_quantity' => 5,
        ]);
        $sales = app(SaleService::class);

        // Variant pricing + snapshot naming.
        $variantSale = $sales->create($team->id, [
            'items' => [['product_id' => $product->id, 'variant_id' => $large->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 200_00]],
        ], $user)['sale'];
        $item = $variantSale->saleItems()->withoutGlobalScope('shop')->first();
        $this->assertSame(200_00, (int) $item->unit_price);
        $this->assertSame('Large', $item->variant_name);
        $this->assertStringContainsString('Large', $item->product_name);
        $this->assertSame(130_00, (int) $item->cost_price);

        // Tier pricing kicks in at the minimum quantity (5 × ₦120 = ₦600).
        $tierSale = $sales->create($team->id, [
            'items' => [['product_id' => $product->id, 'quantity' => 5]],
            'payments' => [['method' => 'cash', 'amount' => 600_00]],
        ], $user)['sale'];
        $this->assertSame(120_00, (int) $tierSale->saleItems()->withoutGlobalScope('shop')->first()->unit_price);
        $this->assertSame(600_00, (int) $tierSale->total);

        // Below the tier threshold the base selling price applies.
        $baseSale = $sales->create($team->id, [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 300_00]],
        ], $user)['sale'];
        $this->assertSame(150_00, (int) $baseSale->saleItems()->withoutGlobalScope('shop')->first()->unit_price);
    }

    public function test_manual_drawer_opening_is_audit_logged(): void
    {
        [$user, $team] = $this->makeShopUser();

        $this->actingAs($user)->get('/pos/hardware')->assertOk();
        $this->actingAs($user)->post('/pos/drawer-opened')->assertRedirect();

        $activity = Activity::where('description', 'drawer.opened')->latest()->first();
        $this->assertNotNull($activity);
        $this->assertSame($team->id, (int) $activity->properties->get('shop_id'));
    }

    public function test_pos_product_grid_filters_by_category(): void
    {
        [$user, $team] = $this->makeShopUser();
        $drinks = Category::withoutGlobalScope('shop')->create(['shop_id' => $team->id, 'name' => 'Drinks']);
        $food = Category::withoutGlobalScope('shop')->create(['shop_id' => $team->id, 'name' => 'Food']);
        $this->makeProduct($team, ['name' => 'ColaCan', 'category_id' => $drinks->id]);
        $this->makeProduct($team, ['name' => 'OrangeJuice', 'category_id' => $drinks->id]);
        $this->makeProduct($team, ['name' => 'RiceBag', 'category_id' => $food->id]);

        $page = $this->actingAs($user)->get('/pos?category_id='.$drinks->id)->assertOk()->viewData('page');
        $this->assertSame(2, $page['props']['products']['total']);
        $this->assertSame('Drinks', $page['props']['categories'][0]['name']);
        $names = array_column($page['props']['products']['data'], 'name');
        $this->assertContains('ColaCan', $names);
        $this->assertNotContains('RiceBag', $names);

        // Search and category compose.
        $combo = $this->actingAs($user)->get('/pos?category_id='.$food->id.'&search=Rice')->assertOk()->viewData('page');
        $this->assertSame(1, $combo['props']['products']['total']);
    }

    public function test_pos_http_checkout_and_history_pages(): void
    {
        [$user, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team, [], 5);

        $this->actingAs($user)->post('/pos/sales', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 150_00]],
            'idempotency_key' => 'http-checkout-1',
        ])->assertRedirect();

        $sale = Sale::query()->first();
        $this->assertNotNull($sale);
        $this->actingAs($user)->get("/sales/{$sale->id}")->assertOk();
        $salesResponse = $this->actingAs($user)->get('/sales')->assertOk();
        $totals = $salesResponse->viewData('page')['props']['totals'];
        $this->assertSame(1, $totals['count']);
        $this->assertSame(150_00, $totals['total']);
        $this->assertSame(150_00, $totals['paid']);
        $this->assertSame(0, $totals['due']);
        $this->actingAs($user)->get('/pos')->assertOk();
        $this->actingAs($user)->get('/reports')->assertOk();
        $export = $this->actingAs($user)->get('/reports/export/sales');
        $export->assertOk();
        $this->assertStringContainsString('INV-000001', $export->streamedContent());
    }
}
