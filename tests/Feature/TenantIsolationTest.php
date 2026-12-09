<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_are_only_visible_in_their_own_shop(): void
    {
        [$userA, $shopA] = $this->makeShopUser();
        [$userB, $shopB] = $this->makeShopUser();

        $productB = $this->makeProduct($shopB, ['name' => 'Secret Sauce B']);

        $this->setShop($shopA);
        $this->assertSame(0, Product::query()->search('Secret Sauce B')->count());
        $this->actingAs($userA)->getJson('/products/search?q=Secret+Sauce+B')->assertOk()->assertJsonCount(0, 'data');

        $this->setShop($shopB);
        $this->assertSame(1, Product::query()->search('Secret Sauce B')->count());

        // Direct URL access across shops is a 404.
        $this->actingAs($userA)->get("/products/{$productB->id}/edit")->assertNotFound();
        $this->actingAs($userA)->delete("/products/{$productB->id}")->assertNotFound();
    }

    public function test_customers_are_isolated_per_shop(): void
    {
        [$userA, $shopA] = $this->makeShopUser();
        [$userB, $shopB] = $this->makeShopUser();
        $customerB = Customer::withoutGlobalScope('shop')->create([
            'shop_id' => $shopB->id, 'name' => 'B Shop Customer', 'phone' => '+2348111111111',
        ]);

        $this->setShop($shopA);
        $this->assertSame(0, Customer::query()->where('phone', '+2348111111111')->count());
        $this->actingAs($userA)->get("/customers/{$customerB->id}")->assertNotFound();
    }

    public function test_sku_and_barcode_uniqueness_is_scoped_per_shop(): void
    {
        [$userA, $shopA] = $this->makeShopUser();
        [$userB, $shopB] = $this->makeShopUser();

        $this->makeProduct($shopA, ['sku' => 'SHARED-1', 'barcode' => '999000']);
        // Same SKU/barcode in another shop is fine.
        $this->makeProduct($shopB, ['sku' => 'SHARED-1', 'barcode' => '999000']);

        // Duplicate within shop A is rejected over HTTP.
        $this->actingAs($userA)->post('/products', [
            'name' => 'Dupe', 'sku' => 'SHARED-1', 'barcode' => '999000',
            'cost_price' => 100, 'selling_price' => 200, 'tax_rate_bps' => 750,
            'is_active' => true, 'track_stock' => true,
        ])->assertSessionHasErrors(['sku', 'barcode']);
    }

    public function test_sale_cannot_include_another_shops_product(): void
    {
        [$userA, $shopA] = $this->makeShopUser();
        [$userB, $shopB] = $this->makeShopUser();
        $foreign = $this->makeProduct($shopB, [], 50);
        $this->setShop($shopA);

        $this->expectException(ValidationException::class);
        app(SaleService::class)->create($shopA->id, [
            'items' => [['product_id' => $foreign->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1_000_000]],
        ], $userA);
    }

    public function test_phone_uniqueness_is_per_shop_for_customers(): void
    {
        [$userA, $shopA] = $this->makeShopUser();
        [$userB, $shopB] = $this->makeShopUser();

        $this->actingAs($userA)->post('/customers', [
            'name' => 'A One', 'phone' => '+2348000000000', 'credit_limit' => 0,
        ])->assertRedirect();

        $this->actingAs($userB)->post('/customers', [
            'name' => 'B One', 'phone' => '+2348000000000', 'credit_limit' => 0,
        ])->assertRedirect();

        $this->actingAs($userA)->post('/customers', [
            'name' => 'A Dupe', 'phone' => '+2348000000000', 'credit_limit' => 0,
        ])->assertSessionHasErrors('phone');
    }
}
