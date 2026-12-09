<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Product;
use App\Models\StockTake;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\Team;
use App\Services\PurchaseService;
use App\Services\StockService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_weighted_average_cost_and_ledger_integrity(): void
    {
        [$user, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team, ['cost_price' => 100_00]);
        $stock = app(StockService::class);

        $stock->apply($team->id, $product, 10, 'opening', 100_00, null, $user);
        $stock->apply($team->id, $product, 10, 'purchase', 200_00, null, $user);

        $level = $stock->levelFor($team->id, $product->id);
        $this->assertSame(20.0, (float) $level->quantity);
        $this->assertSame(150_00, (int) $level->avg_cost);
        $this->assertSame([], $stock->verifyLedger($team->id));
    }

    public function test_negative_stock_is_blocked_by_default_and_allowed_when_shop_opted_in(): void
    {
        [$user, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team, [], 2);
        $stock = app(StockService::class);

        try {
            $stock->apply($team->id, $product, -5, 'sale', 0, null, $user);
            $this->fail('Expected negative stock to be blocked.');
        } catch (DomainException) {
            $this->assertSame(2.0, (float) $stock->levelFor($team->id, $product->id)->quantity);
        }

        $team->update(['allow_negative_stock' => true]);
        $stock->apply($team->id, $product, -5, 'sale', 0, null, $user);
        // Ledger still sums to the (negative) level.
        $this->assertSame(-3.0, (float) $stock->levelFor($team->id, $product->id)->quantity);
        $this->assertSame([], $stock->verifyLedger($team->id));
    }

    public function test_purchase_order_receipt_updates_stock_cost_and_raises_supplier_bill(): void
    {
        [$user, $team] = $this->makeShopUser();
        $supplier = Supplier::withoutGlobalScope('shop')->create([
            'shop_id' => $team->id, 'name' => 'Supply Co', 'payment_terms_days' => 14,
        ]);
        $product = $this->makeProduct($team, ['cost_price' => 100_00], 0);
        $purchases = app(PurchaseService::class);

        $po = $purchases->createPo($team->id, $supplier, [
            ['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 120_00],
        ], $user, ['status' => 'ordered']);
        $item = $po->purchaseOrderItems()->withoutGlobalScope('shop')->first();

        $purchases->receive($po, [['purchase_order_item_id' => $item->id, 'quantity' => 4]], $user);
        $this->assertSame(4.0, (float) app(StockService::class)->levelFor($team->id, $product->id)->quantity);
        $this->assertSame('ordered', $po->fresh()->status);
        $bill = $po->bills()->withoutGlobalScope('shop')->first();
        $this->assertSame(4 * 120_00, (int) $bill->total);
        $this->assertSame(now()->addDays(14)->toDateString(), $bill->due_date->toDateString());

        $purchases->receive($po, [['purchase_order_item_id' => $item->id, 'quantity' => 6]], $user);
        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame(120_00, (int) $product->fresh()->cost_price);
        $this->assertSame(10 * 120_00, (int) $po->bills()->withoutGlobalScope('shop')->sum('total'));
    }

    public function test_stock_overview_page_loads_with_filtered_totals(): void
    {
        [$user, $team] = $this->makeShopUser();
        $this->makeProduct($team, ['cost_price' => 100_00], 10);
        $this->makeProduct($team, ['cost_price' => 200_00], 5);

        $response = $this->actingAs($user)->get('/inventory')->assertOk();
        $totals = $response->viewData('page')['props']['filteredTotals'];
        $this->assertSame(15.0, (float) $totals['quantity']);
        $this->assertSame(2000_00, $totals['value']);
        $this->assertSame(2, $totals['lines']);
    }

    public function test_manual_adjustment_requires_reason_and_posts_to_ledger(): void
    {
        [$user, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team, [], 10);

        $this->actingAs($user)->post('/inventory/adjustments', [
            'reason' => 'damage', 'note' => 'Broken packs',
            'items' => [['product_id' => $product->id, 'quantity' => -3]],
        ])->assertRedirect();

        $this->assertSame(7.0, (float) app(StockService::class)->levelFor($team->id, $product->id)->quantity);
        $this->assertSame([], app(StockService::class)->verifyLedger($team->id));

        $this->actingAs($user)->post('/inventory/adjustments', [
            'reason' => 'damage', 'items' => [['product_id' => $product->id, 'quantity' => -1]],
        ])->assertSessionHasErrors('note');
    }

    public function test_inter_shop_transfer_deducts_source_and_receives_at_destination(): void
    {
        [$user, $source] = $this->makeShopUser();
        $destination = Team::factory()->create();
        Membership::create(['team_id' => $destination->id, 'user_id' => $user->id, 'role' => 'manager']);
        $product = $this->makeProduct($source, ['sku' => 'TRANSFER-1'], 20);
        $this->setShop($source);

        $this->actingAs($user)->post('/inventory/transfers', [
            'destination_shop_id' => $destination->id,
            'items' => [['product_id' => $product->id, 'quantity' => 5]],
        ])->assertRedirect();
        $transfer = StockTransfer::withoutGlobalScope('shop')->first();
        $this->assertSame('pending', $transfer->status);
        $this->assertSame(20.0, (float) app(StockService::class)->levelFor($source->id, $product->id)->quantity);

        $this->actingAs($user)->post("/inventory/transfers/{$transfer->id}/dispatch")->assertRedirect();
        $this->assertSame(15.0, (float) app(StockService::class)->levelFor($source->id, $product->id)->quantity);

        // Switch to destination shop and receive.
        $user->forceFill(['current_team_id' => $destination->id])->save();
        $this->actingAs($user)->post("/inventory/transfers/{$transfer->id}/receive")->assertRedirect();

        $destProduct = Product::withoutGlobalScope('shop')
            ->where('shop_id', $destination->id)->where('sku', 'TRANSFER-1')->first();
        $this->assertNotNull($destProduct);
        $this->assertSame(5.0, (float) app(StockService::class)->levelFor($destination->id, $destProduct->id)->quantity);
        $this->assertSame('received', $transfer->fresh()->status);
        $this->assertSame([], app(StockService::class)->verifyLedger($source->id));
        $this->assertSame([], app(StockService::class)->verifyLedger($destination->id));
    }

    public function test_stock_take_approval_posts_variances(): void
    {
        [$user, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team, [], 10);

        $this->actingAs($user)->post('/inventory/stock-takes')->assertRedirect();
        $take = StockTake::query()->first();
        $item = $take->stockTakeItems()->withoutGlobalScope('shop')->first();

        $this->actingAs($user)->put("/inventory/stock-takes/{$take->id}", [
            'counts' => [['stock_take_item_id' => $item->id, 'counted_quantity' => 8]],
        ])->assertRedirect();
        $this->actingAs($user)->post("/inventory/stock-takes/{$take->id}/approve")->assertRedirect();

        $this->assertSame(8.0, (float) app(StockService::class)->levelFor($team->id, $product->id)->quantity);
        $this->assertSame('approved', $take->fresh()->status);
    }
}
