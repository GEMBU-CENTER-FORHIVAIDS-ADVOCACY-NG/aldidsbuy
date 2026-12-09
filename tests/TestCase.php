<?php

namespace Tests;

use App\Enums\ShopRole;
use App\Models\Membership;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Services\StockService;
use App\ShopContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Create a user who owns (or is a member of) a fresh shop; returns [user, team]. */
    protected function makeShopUser(ShopRole $role = ShopRole::Owner, array $teamOverrides = []): array
    {
        $user = User::factory()->create();
        $team = Team::factory()->create(array_merge([
            'currency_code' => 'NGN', 'currency_symbol' => '₦', 'currency_decimals' => 2,
            'tax_inclusive' => true, 'tax_rate_bps' => 750,
        ], $teamOverrides));
        Membership::create(['team_id' => $team->id, 'user_id' => $user->id, 'role' => $role->value]);
        $user->forceFill(['current_team_id' => $team->id])->save();
        app(ShopContext::class)->set($team);

        return [$user, $team];
    }

    protected function setShop(Team $team): void
    {
        app(ShopContext::class)->set($team);
    }

    protected function makeProduct(Team $team, array $overrides = [], int $stock = 0): Product
    {
        $product = Product::withoutGlobalScope('shop')->create(array_merge([
            'shop_id' => $team->id,
            'name' => 'Test Product '.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'cost_price' => 100_00,
            'selling_price' => 150_00,
            'tax_rate_bps' => 750,
            'reorder_level' => 5,
            'is_active' => true,
            'track_stock' => true,
        ], $overrides));

        if ($stock !== 0) {
            $this->setShop($team);
            app(StockService::class)->apply($team->id, $product, $stock, 'opening', (int) $product->cost_price);
        }

        return $product;
    }
}
